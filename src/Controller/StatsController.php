<?php

namespace App\Controller;

use App\Repository\ReferenciaRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/stats')]
#[IsGranted('ROLE_ADMIN')]
class StatsController extends AbstractController
{
    #[Route('', name: 'app_stats', methods: ['GET'])]
    public function index(ReferenciaRepository $repo): Response
    {
        return $this->render('stats/index.html.twig', [
            'totals'    => $repo->getStatsTotals(),
            'byYear'    => $repo->getStatsByYear(),
            'byType'    => $repo->getStatsByType(),
            'byJournal' => $repo->getStatsByJournal(10),
            'byAuthor'  => $repo->getStatsByAuthor(),
        ]);
    }
}
