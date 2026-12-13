<?php

namespace App\Controller\Club;

use App\Controller\ExtendedController;
use App\Entity\SubTask;
use App\Entity\Task;
use App\Entity\User;
use App\Form\SubTaskCompleteFormType;
use App\Security\Voter\SubTaskVoter;
use App\Service\Maintenance\ContributionManager;
use App\Service\ClubResolver;
use App\Service\Maintenance\DuplicateContributionException;
use App\Service\SubdomainService;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Le temps passé par les membres sur une sous-tâche ouverte.
 */
#[Route('/tasks/{taskId}/subtasks/{subTaskId}/contributions', host: '{subdomain}.%domain%', requirements: ['subdomain' => '(?!www|app).*', 'taskId' => '\d+', 'subTaskId' => '\d+'])]
#[IsGranted('VIEW')]
class ContributionController extends ExtendedController
{
    public function __construct(
        SubdomainService $subdomainService,
        private readonly ClubResolver $clubResolver,
        private readonly ContributionManager $contributionManager,
    ) {
        parent::__construct($subdomainService);
    }

    #[Route('/save', name: 'club_subtask_contribution_save', methods: ['POST'])]
    #[IsGranted(SubTaskVoter::CONTRIBUTE, 'subTask')]
    public function save(
        #[MapEntity(id: 'taskId')] Task $task,
        #[MapEntity(id: 'subTaskId')] SubTask $subTask,
        Request $request,
    ): Response {
        $redirect = $this->redirectToRoute('club_subtask_show', [
            'taskId' => $task->getId(),
            'id' => $subTask->getId(),
        ]);

        // Le sous-domaine fixe le club : une sous-tâche d'un autre club n'existe pas ici, même pour un membre des deux
        if ($subTask->getTask() !== $task || $task->getClub() !== $this->clubResolver->resolve()) {
            throw $this->createNotFoundException();
        }

        // Le formulaire du bloc « Suivi du temps » : le bouton « Clôturer » l'envoie à club_subtask_complete avec le
        // valideur, « Enregistrer le temps » l'envoie ici, où le valideur ne compte pas.
        $form = $this->createForm(SubTaskCompleteFormType::class, $subTask, [
            'subtask' => $subTask,
            'with_done_by' => false,
            'allow_extra_fields' => true,
        ]);
        $form->handleRequest($request);

        if (!$form->isSubmitted() || !$form->isValid()) {
            $this->addFlash('error', 'invalidContribution');

            return $redirect;
        }

        $user = $this->getUser();
        if (!$user instanceof User) {
            throw $this->createAccessDeniedException();
        }

        try {
            $this->contributionManager->save($subTask, $user);
        } catch (DuplicateContributionException) {
            $this->addFlash('error', 'duplicateContribution');

            return $redirect;
        }

        $this->addFlash('success', 'timeSpentSaved');

        return $redirect;
    }
}
