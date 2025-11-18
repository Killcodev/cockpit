<?php

namespace App\Repository;

use App\Entity\Task;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Task>
 */
class TaskRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Task::class);
    }

    public function getMaxPosition(?\App\Entity\Board $board = null, ?\App\Entity\Column $column = null): int
    {
        $qb = $this->createQueryBuilder('t')
            ->select('MAX(t.position) as maxPosition');

        if ($column) {
            $qb->andWhere('t.boardColumn = :column')
                ->setParameter('column', $column);
        } elseif ($board) {
            $qb->andWhere('t.board = :board')
                ->andWhere('t.boardColumn IS NULL')
                ->setParameter('board', $board);
        } else {
            $qb->andWhere('t.board IS NULL')
                ->andWhere('t.boardColumn IS NULL');
        }

        $result = $qb->getQuery()->getSingleScalarResult();

        return $result ? (int) $result : 0;
    }

    //    /**
    //     * @return Task[] Returns an array of Task objects
    //     */
    //    public function findByExampleField($value): array
    //    {
    //        return $this->createQueryBuilder('t')
    //            ->andWhere('t.exampleField = :val')
    //            ->setParameter('val', $value)
    //            ->orderBy('t.id', 'ASC')
    //            ->setMaxResults(10)
    //            ->getQuery()
    //            ->getResult()
    //        ;
    //    }

    //    public function findOneBySomeField($value): ?Task
    //    {
    //        return $this->createQueryBuilder('t')
    //            ->andWhere('t.exampleField = :val')
    //            ->setParameter('val', $value)
    //            ->getQuery()
    //            ->getOneOrNullResult()
    //        ;
    //    }
}
