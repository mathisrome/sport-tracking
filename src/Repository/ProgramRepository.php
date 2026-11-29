<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Program;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Program>
 */
class ProgramRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Program::class);
    }

    /**
     * The programs this user wrote, archived ("deleted") ones included: the athlete's quota (§3).
     */
    public function countAuthoredBy(User $author): int
    {
        return $this->count(['author' => $author]);
    }

    /**
     * The programs the user follows or wrote (for their athletes), archived last, newest first.
     *
     * @return list<Program>
     */
    public function findForUser(User $user): array
    {
        /* @var list<Program> */
        return $this->createQueryBuilder('p')
            ->addSelect('athlete', 'author')
            ->join('p.athlete', 'athlete')
            ->join('p.author', 'author')
            ->where('p.athlete = :user OR p.author = :user')
            ->setParameter('user', $user)
            ->addOrderBy("CASE WHEN p.status = 'archived' THEN 1 ELSE 0 END")
            ->addOrderBy('p.createdAt', 'DESC')
            ->addOrderBy('p.id', 'DESC')
            ->getQuery()
            ->getResult();
    }
}
