<?php

namespace App\Controller\Admin;

use App\Controller\ExtendedController;
use App\Service\Usage\ClubState;
use App\Service\Usage\Report;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/admin', host: 'www.%domain%')]
#[IsGranted('ROLE_ADMIN')]
class DashboardController extends ExtendedController
{
    #[Route('', name: 'admin_dashboard')]
    public function index(Report $report): Response
    {
        $weeks = $report->weeks();

        return $this->render('admin/dashboard.html.twig', [
            'overview' => $report->overview(),
            'weeks' => $weeks,
            'weekMax' => max(1, ...array_column($weeks, 'actions')),
            'clubs' => $report->clubs(),
            'features' => $report->features(),
            'states' => ClubState::cases(),
            'domain' => $this->getParameter('domain'),
        ]);
    }
}
