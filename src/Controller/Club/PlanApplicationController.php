<?php

namespace App\Controller\Club;

use App\Entity\PlanApplication;
use App\Form\ActivityFormType;
use App\Repository\Paginator;
use App\Service\ClubResolver;
use App\Service\PdfRenderer;
use App\Service\SubdomainService;
use App\Repository\TaskRepository;
use App\Controller\ExtendedController;
use App\Service\Maintenance\TaskStatusService;
use Doctrine\ORM\EntityManagerInterface;
use Endroid\QrCode\QrCode;
use Endroid\QrCode\Writer\PngWriter;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use App\Repository\PlanApplicationRepository;
use Symfony\Component\HttpFoundation\Request;
use App\Form\Filter\PlanApplicationFilterType;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use SlopeIt\BreadcrumbBundle\Attribute\Breadcrumb;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/plans/applications', host: '{subdomain}.%domain%', requirements: ['subdomain' => '(?!www|app).*'])]
#[IsGranted('VIEW')]
class PlanApplicationController extends ExtendedController
{
    public function __construct(
        SubdomainService $subdomainService,
        private readonly ClubResolver $clubResolver,
        private readonly PlanApplicationRepository $applicationRepository,
        private readonly TaskRepository $taskRepository,
        private readonly TaskStatusService $taskStatusService,
        private readonly EntityManagerInterface $entityManager,
        private readonly PdfRenderer $pdfRenderer,
    ) {
        parent::__construct($subdomainService);
    }

    #[Route('', name: 'club_plan_applications')]
    #[Breadcrumb([
        ['label' => 'home', 'route' => 'club_dashboard'],
        ['label' => 'plans', 'route' => 'club_plans'],
        ['label' => 'applications'],
    ])]
    public function index(Request $request): Response
    {
        $club = $this->clubResolver->resolve();

        // Handle filters with default status 'active' (hide cancelled applications)
        $filterForm = $this->createFilter(PlanApplicationFilterType::class, ['cancelled' => '0'], [
            'club' => $club,
        ]);
        $filterForm->handleRequest($request);

        // Build query with filters (getData() falls back to defaults when the form is not submitted)
        $qb = $this->applicationRepository->queryAll();
        $filters = $filterForm->getData() ?? [];
        if (!empty($filters['plan'])) {
            $qb = $this->applicationRepository->filterByPlan($qb, $filters['plan']);
        }
        if (!empty($filters['equipment'])) {
            $qb = $this->applicationRepository->filterByEquipment($qb, $filters['equipment']);
        }
        if (!empty($filters['equipmentType'])) {
            $qb = $this->applicationRepository->filterByEquipmentType($qb, $filters['equipmentType']);
        }
        if (isset($filters['cancelled']) && $filters['cancelled'] !== '') {
            $qb = $this->applicationRepository->filterByCancelled($qb, $filters['cancelled'] === '1');
        }
        if (!empty($filters['dueDate']) && $filters['dueDate'] !== 'all') {
            $qb = $this->applicationRepository->filterByDueDate($qb, $filters['dueDate']);
        }

        $qb = $this->applicationRepository->orderByDueDate($qb, 'ASC');

        $applications = Paginator::paginate(
            $qb,
            $request->query->getInt('page', 1),
            20
        );

        return $this->render('club/plan/application/index.html.twig', [
            'club' => $club,
            'applications' => $applications,
            'filterForm' => $filterForm->createView(),
        ]);
    }

    #[Route('/{id}', name: 'club_plan_application_show', requirements: ['id' => '\d+'])]
    #[IsGranted('VIEW', 'application')]
    #[Breadcrumb([
        ['label' => 'home', 'route' => 'club_dashboard'],
        ['label' => 'plans', 'route' => 'club_plans'],
        ['label' => 'applications', 'route' => 'club_plan_applications'],
        ['label' => '$application.plan.name'],
    ])]
    public function show(PlanApplication $application): Response
    {
        $club = $this->clubResolver->resolve();

        // Get tasks for this application
        $qb = $this->taskRepository->queryAll();
        $qb = $this->taskRepository->filterByPlanApplication($qb, $application);
        // Order by plan position to respect maintenance plan ordering
        $qb = $this->taskRepository->orderByPlanPosition($qb, 'ASC');

        $tasks = $qb->getQuery()->getResult();

        return $this->render('club/plan/application/show.html.twig', [
            'club' => $club,
            'application' => $application,
            'tasks' => $tasks,
        ]);
    }

    #[Route('/{id}/cancel', name: 'club_plan_application_cancel', methods: ['POST'], requirements: ['id' => '\d+'])]
    #[IsGranted('MANAGE', 'application')]
    public function cancel(PlanApplication $application, Request $request): Response
    {
        $form = $this->createForm(ActivityFormType::class, null, [
            'required' => false,
            'label' => 'cancellationReason',
            'placeholder' => 'optionalReason',
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $data = $form->getData();
            $this->taskStatusService->handleCancelApplication($application, $this->getUser(), $data['message'] ?? null);
            $this->addFlash('success', 'planApplicationCancelled');

            return $this->redirectToRoute('club_plan_applications');
        }

        $this->addFlash('error', 'invalidRequest');
        return $this->redirectToRoute('club_plan_application_show', ['id' => $application->getId()]);
    }

    #[Route('/{id}/print', name: 'club_plan_application_print', requirements: ['id' => '\d+'])]
    #[IsGranted('VIEW', 'application')]
    public function print(PlanApplication $application, Request $request): Response
    {
        $club = $this->clubResolver->resolve();

        // Get tasks for this application ordered by plan position
        $qb = $this->taskRepository->queryAll();
        $qb = $this->taskRepository->filterByPlanApplication($qb, $application);

        // Order by plan position to respect maintenance plan ordering
        $qb = $this->taskRepository->orderByPlanPosition($qb, 'ASC');

        $tasks = $qb->getQuery()->getResult();

        // Paysage par défaut : le format historique de la carte
        $orientation = $request->query->get('orientation') === 'portrait' ? 'portrait' : 'landscape';

        // Une seule image par carte : dompdf l'embarque une fois et la redessine sur chaque page.
        $url = $this->generateUrl('club_plan_application_show', [
            'subdomain' => $club->getSubdomain(),
            'id' => $application->getId(),
        ], UrlGeneratorInterface::ABSOLUTE_URL);

        $html = $this->renderView('club/plan/application/print.html.twig', [
            'qrCode' => (new PngWriter())->write(new QrCode($url, size: 300, margin: 0))->getDataUri(),
            'orientation' => $orientation,
            'club' => $club,
            'application' => $application,
            'tasks' => $tasks,
        ]);

        if ($request->query->getBoolean('preview') || $request->query->getBoolean('previw')) {
            return new Response($html);
        }

        $filename = sprintf(
            'carte-travail-%s-%s.pdf',
            $application->getPlan()->getName(),
            $application->getEquipment()->getName()
        );

        // 47,5 points : la première ligne du pied de page ; 34 points : la marge droite de 12 mm.
        return $this->pdfRenderer->inlineResponse($html, $filename, 47.5, 7, 34);
    }
}
