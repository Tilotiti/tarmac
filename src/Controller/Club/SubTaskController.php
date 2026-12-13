<?php

namespace App\Controller\Club;

use App\Controller\ExtendedController;
use App\Entity\Anomaly;
use App\Entity\Contribution;
use App\Entity\Enum\ActivityType;
use App\Entity\SubTask;
use App\Entity\Task;
use App\Entity\Activity;
use App\Entity\Membership;
use App\Form\SubTaskType;
use App\Form\ActivityFormType;
use App\Form\ContributionItemType;
use App\Form\ContributionListFormType;
use App\Form\SubTaskCompleteFormType;
use App\Repository\MembershipRepository;
use App\Security\Voter\AnomalyVoter;
use App\Security\Voter\SubTaskVoter;
use App\Security\Voter\TaskVoter;
use App\Service\ClubResolver;
use App\Service\Maintenance\AnomalyStatusService;
use App\Service\Maintenance\SubTaskOrderer;
use App\Service\Maintenance\TaskStatusService;
use App\Service\SubdomainService;
use App\Service\CommentNotificationService;
use Doctrine\ORM\EntityManagerInterface;
use League\Flysystem\Filesystem;
use SlopeIt\BreadcrumbBundle\Attribute\Breadcrumb;
use SlopeIt\BreadcrumbBundle\Service\BreadcrumbBuilder;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Route('/tasks/{taskId}/subtasks', host: '{subdomain}.%domain%', requirements: ['subdomain' => '(?!www|app).*', 'taskId' => '\d+'])]
#[IsGranted('ROLE_USER')]
class SubTaskController extends ExtendedController
{
    public function __construct(
        SubdomainService $subdomainService,
        private readonly ClubResolver $clubResolver,
        private readonly TaskStatusService $taskStatusService,
        private readonly SubTaskOrderer $subTaskOrderer,
        private readonly EntityManagerInterface $entityManager,
        private readonly MembershipRepository $membershipRepository,
        private readonly Filesystem $s3Filesystem,
        private readonly TranslatorInterface $translator,
        private readonly CommentNotificationService $commentNotificationService,
        private readonly AnomalyStatusService $anomalyStatusService,
    ) {
        parent::__construct($subdomainService);
    }

    #[Route('/new', name: 'club_subtask_new', methods: ['GET', 'POST'])]
    #[IsGranted(TaskVoter::CREATE_SUBTASK, 'task')]
    public function new(
        #[MapEntity(id: 'taskId')] Task $task,
        Request $request,
        BreadcrumbBuilder $breadcrumbBuilder
    ): Response {

        $club = $this->clubResolver->resolve();

        // Configure breadcrumb programmatically
        $breadcrumbBuilder
            ->addItem('home', 'club_dashboard')
            ->addItem('tasks', 'club_tasks')
            ->addItem($task->getTitle(), 'club_task_show', ['id' => $task->getId()])
            ->addItem('newSubTask');

        $subTask = new SubTask();
        $subTask->setTask($task);
        $subTask->setCreatedBy($this->getUser());

        // If task is priority, inherit to new subtask
        if ($task->isPriority()) {
            $subTask->setPriority(true);
        }

        // Created from an anomaly: pre-filled from it, linked to it once saved
        $anomaly = $this->resolveRequestedAnomaly($request, $task);

        if ($anomaly !== null) {
            $subTask->setTitle($anomaly->getTitle());
            $subTask->setDescription($anomaly->getDescription());
        }

        $existingSubTasks = $task->getSubTasks()->toArray();

        $form = $this->createForm(SubTaskType::class, $subTask, [
            'club' => $task->getClub(),
            'can_manage_specialisations' => $this->isGranted('MANAGE', $club),
            'position_choices' => $existingSubTasks,
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            // Ensure priority inheritance if task is priority
            if ($task->isPriority() && !$subTask->isPriority()) {
                $subTask->setPriority(true);
            }

            // Emplacement choisi dans le formulaire : fin (défaut), début, ou après une
            // sous-tâche existante. addSubTask() est nécessaire pour que l'orderer voie
            // la nouvelle sous-tâche, qui n'est pas encore persistée.
            $task->addSubTask($subTask);
            $insertPosition = $form->has('insertPosition')
                ? (string) $form->get('insertPosition')->getData()
                : SubTaskType::INSERT_AT_END;

            $after = null;
            if ($insertPosition !== SubTaskType::INSERT_AT_END && $insertPosition !== SubTaskType::INSERT_AT_START) {
                foreach ($existingSubTasks as $candidate) {
                    if ((string) $candidate->getId() === $insertPosition) {
                        $after = $candidate;
                        break;
                    }
                }
            }

            $this->subTaskOrderer->insert(
                $task,
                $subTask,
                $after,
                $insertPosition === SubTaskType::INSERT_AT_START
            );

            $this->entityManager->persist($subTask);
            $this->entityManager->flush();

            // Log subtask creation activity
            $activity = new Activity();
            $activity->setTask($task);
            $activity->setSubTask($subTask);
            $activity->setType(ActivityType::CREATED);
            $activity->setUser($this->getUser());
            $this->entityManager->persist($activity);
            $this->entityManager->flush();

            $this->addFlash('success', 'subTaskCreated');

            if ($anomaly !== null) {
                $this->anomalyStatusService->handleLinkSubTasks($anomaly, [$subTask], $this->getUser());

                return $this->redirectToRoute('club_anomaly_show', ['id' => $anomaly->getId()]);
            }

            return $this->redirectToRoute('club_task_show', ['id' => $task->getId()]);
        }

        return $this->render('club/task/subtask/new.html.twig', [
            'club' => $club,
            'task' => $task,
            'subTask' => $subTask,
            'anomaly' => $anomaly,
            'form' => $form,
        ]);
    }

    /**
     * Anomaly this subtask is being created for, when reached from an anomaly.
     * Returns null unless the user may link subtasks to it and it concerns the
     * same equipment as the task.
     */
    private function resolveRequestedAnomaly(Request $request, Task $task): ?Anomaly
    {
        $anomalyId = $request->query->getInt('anomaly');

        if ($anomalyId <= 0) {
            return null;
        }

        $anomaly = $this->entityManager->getRepository(Anomaly::class)->find($anomalyId);

        if (!$anomaly instanceof Anomaly
            || $anomaly->getEquipment() !== $task->getEquipment()
            || !$this->isGranted(AnomalyVoter::LINK_TASK, $anomaly)
        ) {
            return null;
        }

        return $anomaly;
    }

    #[Route('/{id}/edit', name: 'club_subtask_edit', methods: ['GET', 'POST'], requirements: ['id' => '\d+'])]
    #[IsGranted(SubTaskVoter::EDIT, 'subTask')]
    #[Breadcrumb([
        ['label' => 'home', 'route' => 'club_dashboard'],
        ['label' => 'tasks', 'route' => 'club_tasks'],
        ['label' => '$subTask.task.title', 'route' => 'club_task_show', 'routeParameters' => ['id' => '$subTask.task.id']],
        ['label' => 'editSubTask'],
    ])]
    public function edit(SubTask $subTask, Request $request): Response
    {

        $club = $this->clubResolver->resolve();
        $task = $subTask->getTask();

        $form = $this->createForm(SubTaskType::class, $subTask, [
            'club' => $task->getClub(),
            'can_manage_specialisations' => $this->isGranted('MANAGE', $club),
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->entityManager->flush();

            // Log subtask edit activity
            $activity = new Activity();
            $activity->setTask($task);
            $activity->setSubTask($subTask);
            $activity->setType(ActivityType::EDITED);
            $activity->setUser($this->getUser());
            $this->entityManager->persist($activity);
            $this->entityManager->flush();

            $this->addFlash('success', 'subTaskUpdated');

            return $this->redirectToRoute('club_subtask_show', [
                'taskId' => $task->getId(),
                'id' => $subTask->getId(),
            ]);
        }

        return $this->render('club/task/subtask/edit.html.twig', [
            'club' => $club,
            'task' => $task,
            'subTask' => $subTask,
            'form' => $form,
        ]);
    }

    #[Route('/{id}', name: 'club_subtask_show', methods: ['GET', 'POST'], requirements: ['id' => '\d+'])]
    #[IsGranted(SubTaskVoter::VIEW, 'subTask')]
    public function show(SubTask $subTask, Request $request, BreadcrumbBuilder $breadcrumbBuilder): Response
    {
        $club = $this->clubResolver->resolve();
        $task = $subTask->getTask();
        $user = $this->getUser();

        // Configure breadcrumb
        $breadcrumbBuilder
            ->addItem('home', 'club_dashboard')
            ->addItem('tasks', 'club_tasks')
            ->addItem($task->getTitle(), 'club_task_show', ['id' => $task->getId()])
            ->addItem($subTask->getTitle());

        // Complete form (if user can do the subtask)
        $completeForm = null;
        $completeFormBlockedReason = null;
        $contributionUsedMembershipIds = [];
        $contributionAllMembershipIds = [];
        if (!$subTask->isDone() && $subTask->getStatus() === 'open') {
            if ($this->isGranted(SubTaskVoter::DO, $subTask)) {
                $contributions = $subTask->getContributions()->toArray();
                $initialDoneBy = $subTask->getDoneBy();
                if ($initialDoneBy === null && $user instanceof \App\Entity\User) {
                    $initialDoneBy = $user;
                }
                $completeForm = $this->createForm(SubTaskCompleteFormType::class, $subTask, [
                    'subtask' => $subTask,
                    'initial_done_by' => $initialDoneBy,
                ]);
                $contributionUsedMembershipIds = array_map(fn ($c) => $c->getMembership()->getId(), $contributions);
                $contributionAllMembershipIds = array_map(fn ($m) => $m->getId(), $this->membershipRepository->findBy(['club' => $club], ['id' => 'ASC']));
            } else {
                if ($task->getEquipment()->getType()->isAircraft()) {
                    $pilotCount = $this->membershipRepository->count([
                        'club' => $club,
                        'isPilote' => true,
                    ]);
                    $completeFormBlockedReason = $pilotCount === 0
                        ? 'noPilotAvailableForAircraftSubtaskCompletion'
                        : 'pilotRequiredForAircraftSubtaskCompletion';
                } else {
                    $completeFormBlockedReason = 'accessDenied';
                }
            }
        }

        // Temps passé : la liste des contributions, modifiable sans clôturer la sous-tâche
        $contributionForm = null;
        $contributionUsedMembershipIdsForList = [];
        if ($subTask->getStatus() === 'open' && $this->isGranted(SubTaskVoter::CONTRIBUTE, $subTask)) {
            $contributionUsedMembershipIdsForList = array_map(
                fn (Contribution $contribution) => $contribution->getMembership()->getId(),
                $subTask->getContributions()->toArray(),
            );
            $contributionForm = $this->createForm(ContributionListFormType::class, $subTask);
            $currentMembership = $this->membershipRepository->findOneBy(['user' => $user, 'club' => $club]);
            if ($currentMembership instanceof Membership && !in_array($currentMembership->getId(), $contributionUsedMembershipIdsForList, true)) {
                // La personne connectée trouve sa ligne prête, avec 1 h, comme l'ancien bloc « Ma contribution »
                $contributionForm->get('contributions')->add((string) count($contributionUsedMembershipIdsForList), ContributionItemType::class, [
                    'club' => $club,
                    'current_membership' => $currentMembership,
                    'data' => (new Contribution())->setMembership($currentMembership)->setTimeSpent('1'),
                ]);
            }
            if ($contributionAllMembershipIds === []) {
                $contributionAllMembershipIds = array_map(fn ($m) => $m->getId(), $this->membershipRepository->findBy(['club' => $club], ['id' => 'ASC']));
            }
        }

        // Comment form
        $commentForm = null;
        if ($this->isGranted(SubTaskVoter::COMMENT, $subTask)) {
            $commentForm = $this->createForm(ActivityFormType::class, null, [
                'label' => 'comment',
                'placeholder' => $this->translator->trans('addComment'),
            ]);
            $commentForm->handleRequest($request);

            if ($commentForm->isSubmitted() && $commentForm->isValid()) {
                $data = $commentForm->getData();

                $activity = new Activity();
                $activity->setTask($task);
                $activity->setSubTask($subTask);
                $activity->setType(ActivityType::COMMENT);
                $activity->setUser($user);
                $activity->setMessage($data['message']);

                $this->entityManager->persist($activity);
                $this->entityManager->flush();

                // Send email notifications to users with activity on the subtask
                $this->commentNotificationService->sendSubTaskCommentNotifications($subTask, $activity, $user);

                $this->addFlash('success', 'commentAdded');

                return $this->redirectToRoute('club_subtask_show', ['taskId' => $task->getId(), 'id' => $subTask->getId()]);
            }
        }

        return $this->render('club/task/subtask/show.html.twig', [
            'club' => $club,
            'task' => $task,
            'subTask' => $subTask,
            'completeForm' => $completeForm?->createView(),
            'completeFormBlockedReason' => $completeFormBlockedReason,
            'contributionForm' => $contributionForm?->createView(),
            'contributionUsedMembershipIdsForList' => $contributionUsedMembershipIdsForList,
            'commentForm' => $commentForm?->createView(),
            'contributionUsedMembershipIds' => $contributionUsedMembershipIds,
            'contributionAllMembershipIds' => $contributionAllMembershipIds,
        ]);
    }

    #[Route('/{id}/complete', name: 'club_subtask_complete', methods: ['POST'], requirements: ['id' => '\d+'])]
    #[IsGranted(SubTaskVoter::DO , 'subTask')]
    public function complete(SubTask $subTask, Request $request): Response
    {
        $club = $this->clubResolver->resolve();
        $task = $subTask->getTask();
        $user = $this->getUser();

        $initialDoneBy = $subTask->getDoneBy();
        if ($initialDoneBy === null && $user instanceof \App\Entity\User) {
            $initialDoneBy = $user;
        }
        $form = $this->createForm(SubTaskCompleteFormType::class, $subTask, [
            'subtask' => $subTask,
            'initial_done_by' => $initialDoneBy,
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            /** @var SubTask $subTask */
            $subTask = $form->getData();
            $doneByUser = $subTask->getDoneBy();
            if ($doneByUser === null) {
                $this->addFlash('error', 'invalidRequest');
                return $this->redirectToRoute('club_subtask_show', ['taskId' => $task->getId(), 'id' => $subTask->getId()]);
            }
            $doneByMembership = $doneByUser
                ? $this->membershipRepository->findOneBy(['user' => $doneByUser, 'club' => $club])
                : null;

            if ($task->getEquipment()->getType()->isAircraft() && (!($doneByMembership instanceof Membership) || !$doneByMembership->isPilote())) {
                $this->addFlash('error', 'pilotRequiredForAircraftSubtaskCompletion');
                return $this->redirectToRoute('club_subtask_show', ['taskId' => $task->getId(), 'id' => $subTask->getId()]);
            }

            // Une ligne envoyée sans membre n'est pas enregistrable : on l'écarte, comme la clôture en masse
            foreach ($subTask->getContributions()->toArray() as $contribution) {
                if ($contribution->getMembership() === null) {
                    $subTask->removeContribution($contribution);
                }
            }

            // If no contributions, auto-create one for doneBy
            if ($subTask->getContributions()->isEmpty() && $doneByMembership instanceof Membership) {
                $subTask->addContribution(
                    (new Contribution())
                        ->setMembership($doneByMembership)
                        ->setTimeSpent('1.0')
                );
            }

            // Deduplicate contributions by membership (merge time spent, prefer existing)
            $byMembership = [];
            foreach ($subTask->getContributions()->toArray() as $contribution) {
                $membership = $contribution->getMembership();
                if (!$membership) {
                    continue;
                }
                $mid = $membership->getId();
                if (!isset($byMembership[$mid])) {
                    $byMembership[$mid] = $contribution;
                } else {
                    $existing = $byMembership[$mid];
                    $toRemove = $contribution;
                    if ($contribution->getId() !== null && $existing->getId() === null) {
                        $existing = $contribution;
                        $toRemove = $byMembership[$mid];
                        $byMembership[$mid] = $contribution;
                    }
                    $mergedTime = (float) ($existing->getTimeSpent() ?? 0) + (float) ($toRemove->getTimeSpent() ?? 0);
                    $existing->setTimeSpent((string) round($mergedTime, 2));
                    $subTask->removeContribution($toRemove);
                }
            }

            $totalTimeSpent = 0.0;
            foreach ($subTask->getContributions() as $contribution) {
                $totalTimeSpent += (float) ($contribution->getTimeSpent() ?? 0);
            }

            $isInspector = $doneByMembership instanceof Membership && $doneByMembership->isInspector();
            if ($totalTimeSpent <= 0 && $subTask->requiresInspection() && !$isInspector) {
                $this->addFlash('error', 'timeSpentZeroRequiresClosed');
                return $this->redirectToRoute('club_subtask_show', ['taskId' => $task->getId(), 'id' => $subTask->getId()]);
            }

            // Mark subtask as done
            $this->taskStatusService->handleSubTaskDone(
                $subTask,
                $doneByUser,
                $isInspector,
                $user
            );

            $this->entityManager->flush();

            $this->addFlash('success', 'subTaskMarkedAsDone');

            // Check if user can inspect the subtask after completion
            // If not, redirect to task page instead of subtask page
            if (!$this->isGranted(SubTaskVoter::INSPECT, $subTask)) {
                return $this->redirectToRoute('club_task_show', ['id' => $task->getId()]);
            }

            return $this->redirectToRoute('club_subtask_show', ['taskId' => $task->getId(), 'id' => $subTask->getId()]);
        }

        $this->addFlash('error', 'invalidRequest');
        return $this->redirectToRoute('club_subtask_show', ['taskId' => $task->getId(), 'id' => $subTask->getId()]);
    }

    #[Route('/{id}/delete-documentation', name: 'club_subtask_delete_documentation', methods: ['GET'], requirements: ['id' => '\d+'])]
    #[IsGranted(SubTaskVoter::EDIT, 'subTask')]
    public function deleteDocumentation(SubTask $subTask, Request $request): Response
    {
        $task = $subTask->getTask();
        $token = $request->query->get('_token');

        if (!$token || !$this->isCsrfTokenValid('del_subtask_doc' . $subTask->getId(), $token)) {
            $this->addFlash('danger', 'invalidToken');
            return $this->redirectToRoute('club_subtask_edit', ['taskId' => $task->getId(), 'id' => $subTask->getId()]);
        }

        if (!$subTask->getDocumentation()) {
            $this->addFlash('warning', 'noDocumentationToDelete');
            return $this->redirectToRoute('club_subtask_edit', ['taskId' => $task->getId(), 'id' => $subTask->getId()]);
        }

        $documentationUrl = $subTask->getDocumentation();
        $parsedUrl = parse_url($documentationUrl);
        $filePath = $parsedUrl['path'] ?? null;

        if ($filePath) {
            $filePath = ltrim($filePath, '/');
            try {
                if ($this->s3Filesystem->fileExists($filePath)) {
                    $this->s3Filesystem->delete($filePath);
                }
            } catch (\Throwable) {
                // Ignore storage deletion issues, but remove DB reference.
            }
        }

        $subTask->setDocumentation(null);
        $activity = new Activity();
        $activity->setTask($task);
        $activity->setSubTask($subTask);
        $activity->setType(ActivityType::EDITED);
        $activity->setUser($this->getUser());
        $this->entityManager->persist($activity);
        $this->entityManager->flush();

        $this->addFlash('success', 'subTaskDocumentationDeleted');

        return $this->redirectToRoute('club_subtask_edit', ['taskId' => $task->getId(), 'id' => $subTask->getId()]);
    }

    #[Route('/{id}/inspect/approve', name: 'club_subtask_inspect_approve', methods: ['POST'], requirements: ['id' => '\d+'])]
    #[IsGranted(SubTaskVoter::INSPECT, 'subTask')]
    public function inspectApprove(SubTask $subTask): Response
    {
        $task = $subTask->getTask();
        $this->taskStatusService->handleSubTaskInspectApprove($subTask, $this->getUser());

        $this->addFlash('success', 'inspectionApproved');

        return $this->redirectToRoute('club_subtask_show', ['taskId' => $task->getId(), 'id' => $subTask->getId()]);
    }

    #[Route('/{id}/inspect/reject', name: 'club_subtask_inspect_reject', methods: ['POST'], requirements: ['id' => '\d+'])]
    #[IsGranted(SubTaskVoter::INSPECT, 'subTask')]
    public function inspectReject(SubTask $subTask, Request $request): Response
    {
        $task = $subTask->getTask();
        $form = $this->createForm(ActivityFormType::class, null, [
            'required' => true,
            'label' => 'rejectionReason',
            'placeholder' => 'explainReason',
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $data = $form->getData();
            $this->taskStatusService->handleSubTaskInspectReject($subTask, $this->getUser(), $data['message'] ?? null);

            $this->addFlash('success', 'inspectionRejected');

            return $this->redirectToRoute('club_subtask_show', ['taskId' => $task->getId(), 'id' => $subTask->getId()]);
        }

        $this->addFlash('error', 'rejectionReasonRequired');
        return $this->redirectToRoute('club_subtask_show', ['taskId' => $task->getId(), 'id' => $subTask->getId()]);
    }

    #[Route('/{id}/cancel', name: 'club_subtask_cancel', methods: ['POST'], requirements: ['id' => '\d+'])]
    #[IsGranted(SubTaskVoter::CANCEL, 'subTask')]
    public function cancel(SubTask $subTask, Request $request): Response
    {

        $form = $this->createForm(ActivityFormType::class, null, [
            'required' => false,
            'label' => 'cancellationReason',
            'placeholder' => 'optionalReason',
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $data = $form->getData();
            $this->taskStatusService->handleCancelSubTask($subTask, $this->getUser(), $data['message'] ?? null);

            $this->addFlash('success', 'subTaskCancelled');

            return $this->redirectToRoute('club_task_show', ['id' => $subTask->getTask()->getId()]);
        }

        $this->addFlash('error', 'invalidRequest');
        return $this->redirectToRoute('club_task_show', ['id' => $subTask->getTask()->getId()]);
    }

    #[Route('/{id}/reopen', name: 'club_subtask_reopen', methods: ['POST'], requirements: ['id' => '\d+'])]
    #[IsGranted(SubTaskVoter::REOPEN, 'subTask')]
    public function reopen(SubTask $subTask, Request $request): Response
    {
        $task = $subTask->getTask();

        $reason = null;
        
        // Try to get reason from form if present (for modal usage)
        if ($request->request->has('activity_form')) {
            $form = $this->createForm(ActivityFormType::class, null, [
                'required' => false,
                'label' => 'reopenReason',
                'placeholder' => 'optionalReason',
            ]);
            $form->handleRequest($request);

            if ($form->isSubmitted() && $form->isValid()) {
                $data = $form->getData();
                $reason = $data['message'] ?? null;
            }
        }

        try {
            $this->taskStatusService->handleSubTaskReopen($subTask, $this->getUser(), $reason);

            $this->addFlash('success', 'subTaskReopened');

            return $this->redirectToRoute('club_subtask_show', [
                'taskId' => $task->getId(),
                'id' => $subTask->getId(),
            ]);
        } catch (\RuntimeException $e) {
            $this->addFlash('error', $e->getMessage());

            return $this->redirectToRoute('club_subtask_show', [
                'taskId' => $task->getId(),
                'id' => $subTask->getId(),
            ]);
        }
    }

    #[Route('/{id}/toggle-priority', name: 'club_subtask_toggle_priority', methods: ['POST'], requirements: ['id' => '\d+'])]
    #[IsGranted('MANAGE')]
    public function togglePriority(SubTask $subTask): Response
    {
        $club = $this->clubResolver->resolve();
        $task = $subTask->getTask();

        // Check user has access to this task's club
        if (!$this->getUser()->hasAccessToClub($club) || $task->getClub() !== $club) {
            $this->addFlash('error', 'accessDenied');
            return $this->redirectToRoute('club_tasks');
        }

        // Toggle priority
        $newPriority = !$subTask->isPriority();
        $subTask->setPriority($newPriority);

        $this->entityManager->flush();

        $this->addFlash('success', $newPriority ? 'subTaskMarkedAsPriority' : 'subTaskUnmarkedAsPriority');

        return $this->redirectToRoute('club_subtask_show', [
            'taskId' => $task->getId(),
            'id' => $subTask->getId(),
        ]);
    }

    #[Route('/{id}/comment', name: 'club_subtask_comment', methods: ['POST'], requirements: ['id' => '\d+'])]
    #[IsGranted(SubTaskVoter::COMMENT, 'subTask')]
    public function addComment(SubTask $subTask, Request $request): Response
    {

        $form = $this->createForm(ActivityFormType::class);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $data = $form->getData();

            $activity = new Activity();
            $activity->setTask($subTask->getTask());
            $activity->setSubTask($subTask);
            $activity->setType(ActivityType::COMMENT);
            $activity->setUser($this->getUser());
            $activity->setMessage($data['message']);

            $this->entityManager->persist($activity);
            $this->entityManager->flush();

            // Send email notifications to users with activity on the subtask
            $this->commentNotificationService->sendSubTaskCommentNotifications($subTask, $activity, $this->getUser());

            $this->addFlash('success', 'commentAdded');
        }

        return $this->redirectToRoute('club_task_show', ['id' => $subTask->getTask()->getId()]);
    }

}

