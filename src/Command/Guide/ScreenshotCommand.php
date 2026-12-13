<?php

namespace App\Command\Guide;

use App\Service\Guide\Screenshot\Diff;
use App\Service\Guide\Seed\DemoSeed;
use App\Service\Guide\Screenshot\Manifest;
use App\Service\Guide\Screenshot\VerifiedStamp;
use Facebook\WebDriver\Exception\TimeoutException;
use Facebook\WebDriver\Remote\RemoteWebElement;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Helper\ProgressBar;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Panther\Client;
use Symfony\Component\Process\Process;

/**
 * Prend les captures de docs/guide/screenshots.yaml avec un Chrome sans interface (Panther), sur des données à elle : elle
 * recrée la base tarmac_guide (app:guide:seed), sert l'app depuis cette base sur son propre port avec le serveur intégré
 * de PHP, puis se connecte avec les comptes du manifeste. Elle ne lit jamais la base locale. Dev seulement.
 *
 * Une capture pose `verified` sur les pages qui la montrent. Avec --check, rien ne s'écrit : les captures fraîches vont
 * dans un dossier temporaire et la commande liste celles qui ont bougé.
 */
#[AsCommand(name: 'app:guide:screenshot', description: 'Prend les captures du guide listées dans docs/guide/screenshots.yaml (dev seulement)')]
final class ScreenshotCommand extends Command
{
    private const string DATABASE = SeedCommand::DATABASE;
    private const string DOMAIN = 'tarmac.localhost';

    /**
     * Entoure les éléments que le lecteur doit trouver, dans l'orange de la charte (--td-glow), à l'extérieur de l'élément
     * pour garder ses couleurs lisibles.
     */
    private const string HIGHLIGHT = <<<'JS'
        const elements = document.querySelectorAll(arguments[0]);
        const ring = getComputedStyle(document.documentElement).getPropertyValue('--td-glow').trim() || '#f4a261';
        elements.forEach(element => {
            element.style.setProperty('outline', '3px solid ' + ring, 'important');
            element.style.setProperty('outline-offset', '4px', 'important');
        });
        return elements.length;
        JS;

    /** CSS pixels kept around a ring: it is 3 px thick, 4 px away from its element. */
    private const int HIGHLIGHT_MARGIN = 10;

    /** The element's box, grown just enough to hold every ring whole. */
    private const string CROP_AROUND_RINGS = <<<'JS'
        const [element, highlight, margin] = arguments;
        const box = element.getBoundingClientRect();
        let [left, top, right, bottom] = [box.left, box.top, box.right, box.bottom];
        document.querySelectorAll(highlight).forEach(ring => {
            const r = ring.getBoundingClientRect();
            left = Math.min(left, r.left - margin);
            top = Math.min(top, r.top - margin);
            right = Math.max(right, r.right + margin);
            bottom = Math.max(bottom, r.bottom + margin);
        });
        return [left, top, right - left, bottom - top, window.devicePixelRatio];
        JS;

    /**
     * La barre de débogage n'a pas sa place dans le guide. Elle arrive après la page : un style la cache quand elle vient.
     * Le focus quitte le champ qu'un autofocus a pris : pas de curseur dans une capture.
     */
    private const string STRIP_DEV_CHROME = <<<'JS'
        if (!document.getElementById('guide-capture-style')) {
            const style = document.createElement('style');
            style.id = 'guide-capture-style';
            style.textContent = '.sf-toolbar, .sf-toolbarreset, [id^="sfwdt"] { display: none !important; }';
            document.head.append(style);
        }
        document.activeElement?.blur();
        JS;

    /**
     * Le même script remplit et envoie le formulaire : aucun rechargement ne vide les champs entre-temps. requestSubmit()
     * déclenche l'événement submit, sur lequel csrf_protection_controller.js ajoute son jeton ; submit() ne le fait pas.
     */
    private const string SUBMIT_LOGIN_FORM = <<<'JS'
        const form = document.querySelector('input[name="_username"]').form;
        form.querySelector('[name="_username"]').value = arguments[0];
        form.querySelector('[name="_password"]').value = arguments[1];
        form.requestSubmit();
        JS;

    public function __construct(
        #[Autowire('%kernel.project_dir%')]
        private readonly string $projectDir,
        #[Autowire('%kernel.environment%')]
        private readonly string $environment,
        #[Autowire('%env(DATABASE_URL)%')]
        private readonly string $databaseUrl,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('only', null, InputOption::VALUE_REQUIRED, 'Seulement les fichiers qui contiennent ce texte')
            ->addOption('port', null, InputOption::VALUE_REQUIRED, 'Port du serveur de capture', '8041')
            ->addOption('timeout', null, InputOption::VALUE_REQUIRED, 'Arrêt après ce nombre de secondes', '600')
            ->addOption('check', null, InputOption::VALUE_NONE, 'Compare les captures fraîches à celles du dépôt, sans rien écrire')
            ->addOption('threshold', null, InputOption::VALUE_REQUIRED, 'Avec --check, % de pixels changés au-delà duquel une capture a bougé', '1');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        // Un plafond explicite : la commande garde quelques images en mémoire à la fois, jamais toute la série.
        ini_set('memory_limit', '512M');
        if ('dev' !== $this->environment) {
            $io->error('app:guide:screenshot tourne en dev seulement.');

            return Command::FAILURE;
        }
        $driver = $this->projectDir.'/drivers/chromedriver';
        if (!is_file($driver)) {
            $io->error('Pas de chromedriver : lancez d\'abord vendor/bin/bdi detect drivers.');

            return Command::FAILURE;
        }

        $guideDir = $this->projectDir.'/docs/guide';
        $manifest = Manifest::load($guideDir.'/screenshots.yaml');
        $only = $input->getOption('only');
        $shots = $manifest->shots(\is_string($only) ? $only : null);
        if ([] === $shots) {
            $io->warning('Aucune capture à prendre.');

            return Command::SUCCESS;
        }

        $port = self::number($input->getOption('port'));
        $host = self::DOMAIN.':'.$port;
        $env = $this->captureEnvironment($port);
        $deadline = time() + self::number($input->getOption('timeout'));
        $check = (bool) $input->getOption('check');
        $outputDir = $check ? sys_get_temp_dir().'/guide-check-'.bin2hex(random_bytes(4)) : $guideDir;

        $io->text('Construction de la base des captures '.self::DATABASE.'…');
        foreach ([
            ['doctrine:database:drop', '--force', '--if-exists'],
            ['doctrine:database:create'],
            ['doctrine:migrations:migrate', '--no-interaction', '--allow-no-migration'],
        ] as $console) {
            $this->console($console, $env);
        }
        // L'invitation reçoit un jeton au hasard comme les autres : le seed l'affiche, les captures l'ouvrent par {invitation}.
        $seeded = $this->console(['app:guide:seed'], $env);
        $invitation = 1 === preg_match('/^'.preg_quote(SeedCommand::INVITATION_LINE, '/').'(\S+)$/m', $seeded, $match)
            ? $match[1]
            : throw new \RuntimeException('app:guide:seed n\'a affiché aucun jeton d\'invitation.');

        $server = new Process(['php', '-S', '127.0.0.1:'.$port, '-t', 'public', 'bin/guide-router.php'], $this->projectDir, $env, timeout: null);
        $server->start();
        $written = [];
        try {
            $this->waitForServer($server, $host);

            $progress = new ProgressBar($output, \count($shots));
            $progress->setFormat(' %current%/%max% [%bar%] %percent:3s%% %elapsed:6s%/%estimated:-6s% %memory:6s% %message%');
            $progress->setMessage('');
            $progress->start();

            $client = Client::createChromeClient($driver, [
                '--headless=new',
                \sprintf('--window-size=%d,%d', $manifest->width, $manifest->height),
                '--hide-scrollbars',
                '--force-device-scale-factor=2',
                '--lang=fr',
                // Le thème clair, quel que soit celui de l'ordinateur : preferredColorScheme 1 vaut clair pour Blink.
                '--blink-settings=preferredColorScheme=1',
            ]);
            $currentUser = false;
            $currentFile = null;
            try {
                foreach ($shots as $shot) {
                    if (time() > $deadline) {
                        $io->warning(\sprintf('Délai dépassé avant %s.', $shot['file']));
                        break;
                    }
                    $progress->setMessage($shot['file']);
                    $currentFile = $shot['file'];
                    if ($shot['user'] !== $currentUser) {
                        $this->login($client, null === $shot['user'] ? null : $manifest->users[$shot['user']], $host);
                        $currentUser = $shot['user'];
                    }
                    $this->capture($client, $shot, $host, $invitation, $outputDir);
                    // Lit le journal du serveur : personne d'autre ne le lit, et php -S se bloque quand le tuyau est plein.
                    $server->isRunning();
                    $written[] = $shot['file'];
                    $progress->advance();
                }
            } catch (\Throwable $exception) {
                // Un délai WebDriver nomme l'adresse, pas la capture : on dit laquelle regarder.
                throw new \RuntimeException(\sprintf('%s : %s', $currentFile ?? 'connexion', $exception->getMessage()), 0, $exception);
            } finally {
                $client->quit();
            }
            $progress->finish();
            $io->newLine(2);
        } finally {
            $server->stop();
        }

        if ($check) {
            return $this->report($io, $written, $outputDir, $guideDir, (is_numeric($threshold = $input->getOption('threshold')) ? (float) $threshold : 1.0) / 100);
        }

        $pages = VerifiedStamp::stamp($guideDir, $written, new \DateTimeImmutable());
        $io->success(\sprintf('%d capture(s) écrite(s) dans docs/guide, %d page(s) datée(s).', \count($written), \count($pages)));

        return Command::SUCCESS;
    }

    /** Une option de la commande en nombre : une valeur qui n'en est pas un arrête la commande. */
    private static function number(mixed $value): int
    {
        return \is_string($value) && ctype_digit($value) ? (int) $value : throw new \InvalidArgumentException(\sprintf('« %s » n\'est pas un nombre entier.', \is_scalar($value) ? (string) $value : get_debug_type($value)));
    }

    /**
     * Les variables des appels à la console et du serveur : la base des captures, aucun e-mail, le domaine des captures.
     * Elles priment sur les fichiers .env, qui n'écrasent jamais une variable déjà posée.
     *
     * SYMFONY_DOTENV_VARS part de l'environnement : le processus courant l'hérite de Dotenv, et un enfant qui le reçoit
     * croit que DATABASE_URL vient d'un fichier .env, qu'il relit alors par-dessus la base des captures.
     *
     * @return array<string, string|false>
     */
    private function captureEnvironment(int $port): array
    {
        $url = preg_replace('#/[^/?]+(\?|$)#', '/'.self::DATABASE.'$1', $this->databaseUrl, 1);
        if (!\is_string($url) || !str_contains($url, '/'.self::DATABASE)) {
            throw new \RuntimeException('Impossible de tirer la base des captures de DATABASE_URL.');
        }

        return [
            'APP_ENV' => 'dev',
            'DATABASE_URL' => $url,
            'DOMAIN' => self::DOMAIN,
            'DEFAULT_URI' => 'http://www.'.self::DOMAIN.':'.$port,
            'MAILER_DSN' => 'null://null',
            'SYMFONY_DOTENV_VARS' => false,
            // libpq lit PGOPTIONS : une requête de la console ou du serveur s'arrête au bout de 60 s.
            'PGOPTIONS' => '-c statement_timeout=60000',
        ];
    }

    /**
     * @param list<string>          $arguments
     * @param array<string, string|false> $env
     */
    private function console(array $arguments, array $env): string
    {
        $process = new Process(['php', 'bin/console', ...$arguments, '--no-ansi'], $this->projectDir, $env, timeout: 300);
        $process->mustRun();

        return $process->getOutput();
    }

    private function waitForServer(Process $server, string $host): void
    {
        for ($i = 0; $i < 50; ++$i) {
            if (!$server->isRunning()) {
                throw new \RuntimeException('Le serveur de capture s\'est arrêté : '.$server->getErrorOutput());
            }
            $socket = @fsockopen('127.0.0.1', (int) explode(':', $host)[1], timeout: 0.2);
            if (\is_resource($socket)) {
                fclose($socket);

                return;
            }
            usleep(200_000);
        }

        throw new \RuntimeException('Le serveur de capture ne répond pas.');
    }

    /** @param string|null $email null déconnecte seulement */
    private function login(Client $client, ?string $email, string $host): void
    {
        // WebDriver efface seulement les cookies du domaine affiché : la session vit sur .tarmac.localhost, on l'efface
        // depuis www.
        $client->request('GET', \sprintf('http://www.%s/guide', $host));
        $client->manage()->deleteAllCookies();
        if (null === $email) {
            return;
        }
        $client->request('GET', \sprintf('http://www.%s/login', $host));
        $client->waitFor('input[name="_username"]', 15);
        $client->executeScript(self::SUBMIT_LOGIN_FORM, [$email, DemoSeed::PASSWORD]);
        // Quitter la page de connexion prouve que les identifiants passent : un échec y ramène, et la capture suivante
        // montrerait le formulaire sans le dire.
        try {
            $client->wait(15)->until(static fn () => !str_contains($client->getCurrentURL(), '/login'));
        } catch (TimeoutException) {
            $alert = $client->getCrawler()->filter('.alert, .invalid-feedback, .toast')->each(static fn ($node): string => $node->text());
            throw new \RuntimeException(\sprintf('Connexion refusée pour %s : %s', $email, implode(' ', $alert) ?: 'la page de connexion est revenue'));
        }
    }

    /** @param array{file: string, url: string, user: ?string, selector: ?string, highlight: ?string, wait: ?string, steps: list<array{click?: string, wait?: string, pause?: string}>} $shot */
    private function capture(Client $client, array $shot, string $host, string $invitation, string $outputDir): void
    {
        // {www} : le site public ; {club} : le Club de Démonstration ; {invitation} : le jeton de l'invitation en attente.
        $client->request('GET', str_replace(['{www}', '{club}', '{invitation}'], ['http://www.'.$host, 'http://demo.'.$host, $invitation], $shot['url']));
        $crawler = $client->waitFor($shot['wait'] ?? 'body', 15);
        $client->executeScript(self::STRIP_DEV_CHROME);
        if ([] !== $shot['steps']) {
            // Stimulus et Bootstrap démarrent après le DOM : une seconde suffit sur un serveur local.
            usleep(1_000_000);
        }
        foreach ($shot['steps'] as $step) {
            if (isset($step['click'])) {
                if (0 === $crawler->filter($step['click'])->count()) {
                    throw new \RuntimeException(\sprintf('rien à cliquer en « %s ».', $step['click']));
                }
                // Un clic du DOM : sans interface, un clic WebDriver ouvre puis referme aussitôt un menu Bootstrap.
                $client->executeScript('document.querySelector(arguments[0]).click()', [$step['click']]);
                usleep(500_000);
            } elseif (isset($step['pause'])) {
                usleep((int) ((float) $step['pause'] * 1_000_000));
            } elseif (isset($step['wait'])) {
                $client->waitFor($step['wait'], 15);
            }
            $crawler = $client->getCrawler();
        }
        $client->executeScript(self::STRIP_DEV_CHROME);
        usleep(200_000);
        if (null !== $shot['highlight'] && 0 === $client->executeScript(self::HIGHLIGHT, [$shot['highlight']])) {
            throw new \RuntimeException(\sprintf('rien à entourer en « %s ».', $shot['highlight']));
        }

        $png = tempnam(sys_get_temp_dir(), 'guide-shot').'.png';
        if (null !== $shot['selector']) {
            $element = $crawler->filter($shot['selector'])->getElement(0);
            if (!$element instanceof RemoteWebElement) {
                throw new \RuntimeException(\sprintf('sélecteur « %s » introuvable.', $shot['selector']));
            }
            $client->executeScript('arguments[0].scrollIntoView({ block: "center" })', [$element]);
            usleep(300_000);
            if (null === $shot['highlight']) {
                $element->takeElementScreenshot($png);
            } else {
                $client->takeScreenshot($png);
                $rect = $client->executeScript(self::CROP_AROUND_RINGS, [$element, $shot['highlight'], self::HIGHLIGHT_MARGIN]);
                $this->crop($png, array_map(static fn (mixed $value): float => is_numeric($value) ? (float) $value : 0.0, \is_array($rect) ? array_values($rect) : []));
            }
        } else {
            $client->takeScreenshot($png);
        }
        $this->writeWebp($png, $outputDir.'/'.$shot['file']);
        @unlink($png);
    }

    /** @param list<string> $written */
    private function report(SymfonyStyle $io, array $written, string $outputDir, string $guideDir, float $threshold): int
    {
        $drifted = [];
        foreach ($written as $file) {
            $expected = $guideDir.'/'.$file;
            $ratio = is_file($expected) ? Diff::ratio($expected, $outputDir.'/'.$file) : 1.0;
            if ($ratio > $threshold) {
                $drifted[$file] = $ratio;
            }
            @unlink($outputDir.'/'.$file);
        }
        if ([] === $drifted) {
            $io->success(\sprintf('%d capture(s) comparée(s), aucune n\'a bougé de plus de %s %%.', \count($written), $threshold * 100));

            return Command::SUCCESS;
        }

        $rows = [];
        foreach ($drifted as $image => $ratio) {
            $rows[] = [$image, \sprintf('%.1f%%', $ratio * 100), implode("\n", VerifiedStamp::pagesShowing($guideDir, [$image])) ?: '(aucune page)'];
        }
        $io->table(['Capture', 'Écart', 'Page(s) à relire'], $rows);
        $io->warning(\sprintf('%d capture(s) sur %d ont bougé. Relisez les pages, puis reprenez les captures sans --check.', \count($drifted), \count($written)));

        return Command::FAILURE;
    }

    /** @param list<float> $rect left, top, width, height (CSS px), device pixel ratio */
    private function crop(string $png, array $rect): void
    {
        if (5 !== \count($rect)) {
            throw new \RuntimeException('The crop box came back malformed.');
        }
        [$left, $top, $width, $height, $ratio] = $rect;
        $image = imagecreatefrompng($png) ?: throw new \RuntimeException(\sprintf('Cannot read %s.', $png));
        $x = max(0, (int) round($left * $ratio));
        $y = max(0, (int) round($top * $ratio));
        $cropped = imagecrop($image, [
            'x' => $x,
            'y' => $y,
            'width' => min(imagesx($image) - $x, (int) round($width * $ratio)),
            'height' => min(imagesy($image) - $y, (int) round($height * $ratio)),
        ]) ?: throw new \RuntimeException(\sprintf('Cannot crop %s.', $png));
        imagepng($cropped, $png);
    }

    private function writeWebp(string $png, string $target): void
    {
        if (!is_dir(\dirname($target))) {
            mkdir(\dirname($target), 0o777, true);
        }
        $image = imagecreatefrompng($png) ?: throw new \RuntimeException(\sprintf('Cannot read %s.', $png));
        imagepalettetotruecolor($image);
        if (!imagewebp($image, $target, 85)) {
            throw new \RuntimeException(\sprintf('Cannot write %s.', $target));
        }
    }
}
