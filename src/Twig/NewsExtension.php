<?php

namespace App\Twig;

use App\Entity\User;
use App\Service\News\Folder;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

class NewsExtension extends AbstractExtension
{
    public function __construct(
        private readonly Folder $folder,
        private readonly Security $security,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function getFunctions(): array
    {
        return [new TwigFunction('has_unread_news', $this->hasUnreadNews(...))];
    }

    /**
     * Vrai quand un article public est plus récent que la dernière visite de la page des nouveautés.
     */
    public function hasUnreadNews(): bool
    {
        $user = $this->security->getUser();
        if (!$user instanceof User) {
            return false;
        }

        try {
            $latest = $this->folder->latestArticleDate();
        } catch (\InvalidArgumentException $exception) {
            // Une entrée mal formée ne doit pas casser chaque page du club : ContentTest la refuse en CI.
            $this->logger->error('Nouveautés illisibles : {message}', ['message' => $exception->getMessage()]);

            return false;
        }

        if (null === $latest) {
            return false;
        }

        $readAt = $user->getNewsReadAt();

        // Un article porte une date sans heure : il compte comme non lu tant que la visite précède son jour.
        return null === $readAt || $readAt < $latest;
    }
}
