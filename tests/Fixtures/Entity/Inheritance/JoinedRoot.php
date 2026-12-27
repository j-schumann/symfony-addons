<?php

namespace Vrok\SymfonyAddons\Tests\Fixtures\Entity\Inheritance;

use Doctrine\ORM\Mapping as ORM;

/**
 * With JOINED inheritance each child has its own table, but its primary key is a foreign key to the
 * root and not auto-increment, although the children inherit generatorType = IDENTITY.
 *
 * @see ORM\ClassMetadataFactory::inheritIdGeneratorMapping()
 */
#[ORM\DiscriminatorColumn(
    name: 'discr',
    type: 'string',
    length: 16
)]
#[ORM\DiscriminatorMap([
    'root'   => JoinedRoot::class,
    'childA' => JoinedChildA::class,
    'childB' => JoinedChildB::class,
])]
#[ORM\Entity]
#[ORM\InheritanceType('JOINED')]
class JoinedRoot
{
    #[ORM\Column]
    #[ORM\GeneratedValue]
    #[ORM\Id]
    public ?int $id = null;
}
