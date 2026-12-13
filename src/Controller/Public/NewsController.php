<?php

namespace App\Controller\Public;

use App\Controller\ExtendedController;
use App\Entity\User;
use App\Service\Markdown;
use App\Service\News\Folder;
use App\Service\User\UserManager;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/news', host: 'www.%domain%')]
class NewsController extends ExtendedController
{
    public function __construct(
        private readonly Folder $folder,
        private readonly UserManager $userManager,
        private readonly Markdown $markdown,
    ) {
    }

    #[Route('', name: 'public_news', methods: ['GET'])]
    public function index(): Response
    {
        $user = $this->getUser();
        $readAt = $user instanceof User ? $user->getNewsReadAt() : null;

        if ($user instanceof User) {
            $this->userManager->markNewsRead($user);
        }

        return $this->render('public/news/index.html.twig', [
            'entries' => $this->folder->all(),
            'readAt' => $readAt,
        ]);
    }

    #[Route('/{name}', name: 'public_news_article', requirements: ['name' => '\d{4}-\d{2}-\d{2}-[a-z0-9-]+'], methods: ['GET'])]
    public function article(string $name): Response
    {
        $entry = $this->folder->article($name) ?? throw new NotFoundHttpException();

        return $this->render('public/news/article.html.twig', [
            'entry' => $entry,
            'body' => $this->markdown->render($entry->body),
        ]);
    }
}
