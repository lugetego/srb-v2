<?php

namespace App\Controller;

use App\Repository\ReferenciaRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/stats')]
#[IsGranted('ROLE_ADMIN')]
class StatsController extends AbstractController
{
    #[Route('/multi-institutional', name: 'app_stats_multi_institutional', methods: ['GET'])]
    public function multiInstitutional(ReferenciaRepository $repo): JsonResponse
    {
        return $this->json($repo->getMultiInstitutionalArticles());
    }

    #[Route('/author-articles', name: 'app_stats_author_articles', methods: ['GET'])]
    public function authorArticles(Request $request, ReferenciaRepository $repo): JsonResponse
    {
        $author = $request->query->getString('author');
        $year   = $request->query->get('year');
        return $this->json($repo->getAuthorArticles($author, $year ?: null));
    }

    #[Route('', name: 'app_stats', methods: ['GET'])]
    public function index(ReferenciaRepository $repo): Response
    {
        return $this->render('stats/index.html.twig', [
            'totals'    => $repo->getStatsTotals(),
            'byYear'    => $repo->getStatsByYear('article'),
            'byType'    => (function() use ($repo): array {
                $result = [];
                for ($y = 2023; $y <= (int) date('Y'); $y++) {
                    $result[$y] = $repo->getStatsByType($y);
                }
                return $result;
            })(),
            'byJournal' => $repo->getStatsByJournal(10),
            'byAuthor'  => $repo->getStatsByAuthor(),
        ]);
    }
}
