<?php

namespace App\Repository;

use App\Entity\Referencia;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

class ReferenciaRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Referencia::class);
    }

    public function buildSearchQuery(array $criteria): QueryBuilder
    {
        $qb = $this->createQueryBuilder('r')
            ->leftJoin('r.authors', 'a')
            ->addSelect('a');

        if (!empty($criteria['title'])) {
            $qb->andWhere('LOWER(r.title) LIKE :title')
               ->setParameter('title', '%' . strtolower($criteria['title']) . '%');
        }

        if (!empty($criteria['type']) && $criteria['type'] !== 'all') {
            $qb->andWhere('LOWER(r.type) = :type')
               ->setParameter('type', strtolower($criteria['type']));
        }

        if (!empty($criteria['author'])) {
            $qb->andWhere('LOWER(r.author) LIKE :author')
               ->setParameter('author', '%' . strtolower($criteria['author']) . '%');
        }

        if (!empty($criteria['keyword'])) {
            $qb->andWhere('LOWER(r.title) LIKE :keyword OR LOWER(r.author) LIKE :keyword OR LOWER(r.abst) LIKE :keyword OR LOWER(r.keywords) LIKE :keyword')
               ->setParameter('keyword', '%' . strtolower($criteria['keyword']) . '%');
        }

        if (empty($criteria['allYears'])) {
            $yearField = ($criteria['type'] ?? '') === 'preprint' ? 'r.yearPreprint' : 'r.yearPub';
            if (!empty($criteria['yearStart'])) {
                $qb->andWhere($yearField . ' >= :yearStart')
                   ->setParameter('yearStart', $criteria['yearStart']);
            }
            if (!empty($criteria['yearEnd'])) {
                $qb->andWhere($yearField . ' <= :yearEnd')
                   ->setParameter('yearEnd', $criteria['yearEnd']);
            }
        }

        return $qb;
    }

    public function getDataTableData(array $params, array $criteria = []): array
    {
        $qb = $this->buildSearchQuery($criteria);

        $countQb = clone $qb;
        $total = (int) $countQb->select('COUNT(DISTINCT r.id)')->getQuery()->getSingleScalarResult();

        $search = $params['search']['value'] ?? '';
        if ($search !== '') {
            $qb->andWhere(
                'LOWER(r.title) LIKE :search OR LOWER(r.author) LIKE :search OR LOWER(r.journal) LIKE :search'
            )->setParameter('search', '%' . strtolower($search) . '%');
        }

        $filteredCountQb = clone $qb;
        $filtered = (int) $filteredCountQb->select('COUNT(DISTINCT r.id)')->getQuery()->getSingleScalarResult();

        // columns: 0=title, 1=author, 2=type, 3=year
        $columnMap = ['r.title', 'r.author', 'r.type', 'r.yearPub'];
        $orderCol = (int) ($params['order'][0]['column'] ?? 3);
        $orderDir = strtoupper($params['order'][0]['dir'] ?? 'DESC') === 'ASC' ? 'ASC' : 'DESC';

        $orderField = $columnMap[$orderCol] ?? 'r.yearPub';

        $qb->select('DISTINCT r')
           ->orderBy($orderField, $orderDir)
           ->addOrderBy('r.yearPreprint', $orderDir)
           ->setFirstResult((int) ($params['start'] ?? 0))
           ->setMaxResults((int) ($params['length'] ?? 25));

        $results = $qb->getQuery()->getResult();

        return ['total' => $total, 'filtered' => $filtered, 'data' => $results];
    }

    public function getTopKeywords(int $limit = 30): array
    {
        $rows = $this->createQueryBuilder('r')
            ->select('r.keywords')
            ->where('r.keywords IS NOT NULL')
            ->andWhere("r.keywords != ''")
            ->getQuery()
            ->getScalarResult();

        $counts = [];
        foreach ($rows as $row) {
            $parts = preg_split('/[;,]/', $row['keywords'] ?? '');
            foreach ($parts as $kw) {
                $kw = trim($kw);
                if ($kw === '') continue;
                if (str_word_count($kw) > 4 || mb_strlen($kw) > 45) continue;
                $key = mb_strtolower($kw);
                if (!isset($counts[$key])) {
                    $counts[$key] = ['label' => $kw, 'count' => 0];
                }
                $counts[$key]['count']++;
            }
        }

        usort($counts, fn($a, $b) => $b['count'] - $a['count']);

        return array_slice($counts, 0, $limit);
    }

    public function getStatsTotals(): array
    {
        $conn = $this->getEntityManager()->getConnection();
        $row  = $conn->fetchAssociative(
            "SELECT
                (SELECT COUNT(*) FROM referencia) as total,
                SUM(doi  IS NOT NULL AND doi  != '') as doi_count,
                SUM(file IS NOT NULL AND file != '') as pdf_count,
                SUM(type = 'article')               as article_count,
                (SELECT COUNT(*) FROM author)        as author_count
             FROM referencia"
        );
        return array_map('intval', $row);
    }

    public function getStatsByYear(): array
    {
        $conn = $this->getEntityManager()->getConnection();
        return $conn->fetchAllAssociative(
            "SELECT COALESCE(year_pub, year_preprint) as year, COUNT(*) as cnt
             FROM referencia
             WHERE COALESCE(year_pub, year_preprint) IS NOT NULL
               AND COALESCE(year_pub, year_preprint) != ''
             GROUP BY year
             ORDER BY year ASC"
        );
    }

    public function getStatsByType(): array
    {
        $conn = $this->getEntityManager()->getConnection();
        return $conn->fetchAllAssociative(
            "SELECT type, COUNT(*) as cnt
             FROM referencia
             WHERE type IS NOT NULL AND type != ''
             GROUP BY type
             ORDER BY cnt DESC"
        );
    }

    public function getStatsByJournal(int $limit = 10): array
    {
        $conn = $this->getEntityManager()->getConnection();
        return $conn->fetchAllAssociative(
            "SELECT journal, COUNT(*) as cnt
             FROM referencia
             WHERE journal IS NOT NULL AND journal != ''
             GROUP BY journal
             ORDER BY cnt DESC
             LIMIT " . (int) $limit
        );
    }

    public function getStatsByAuthor(): array
    {
        $conn = $this->getEntityManager()->getConnection();
        return $conn->fetchAllAssociative(
            "SELECT a.name as author_name,
                    COALESCE(r.year_pub, r.year_preprint) as year,
                    COUNT(r.id) as cnt
             FROM author a
             JOIN referencia_author ra ON ra.author_id  = a.id
             JOIN referencia        r  ON r.id = ra.referencia_id
             WHERE COALESCE(r.year_pub, r.year_preprint) IS NOT NULL
               AND COALESCE(r.year_pub, r.year_preprint) != ''
             GROUP BY a.id, a.name, year
             ORDER BY a.name ASC, year ASC"
        );
    }

    public function getNextPreprintNumber(int $year): string
    {
        $conn = $this->getEntityManager()->getConnection();
        $max  = (int) $conn->fetchOne(
            "SELECT COALESCE(MAX(CAST(SUBSTRING_INDEX(report_number, '-', -1) AS UNSIGNED)), 0)
               FROM referencia
              WHERE report_number LIKE :pattern",
            ['pattern' => 'UNAM-CCM-' . $year . '-%']
        );

        return 'UNAM-CCM-' . $year . '-' . ($max + 1);
    }
}
