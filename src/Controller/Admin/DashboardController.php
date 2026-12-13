<?php

namespace App\Controller\Admin;

use App\Controller\ExtendedController;
use App\Service\Usage\ClubState;
use App\Service\Usage\Period;
use App\Service\Usage\Report;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/admin', host: 'www.%domain%')]
#[IsGranted('ROLE_ADMIN')]
class DashboardController extends ExtendedController
{
    #[Route('', name: 'admin_dashboard')]
    public function index(Request $request, Report $report): Response
    {
        $period = Period::tryFrom($request->query->getString('period')) ?? Period::Week;

        return $this->render('admin/dashboard.html.twig', [
            'overview' => $report->overview(),
            'history' => $report->history(null, $period),
            'period' => $period,
            'periods' => Period::cases(),
            'clubs' => $report->clubs(),
            'features' => $report->features(),
            'states' => ClubState::cases(),
            'domain' => $this->getParameter('domain'),
        ]);
    }
}
