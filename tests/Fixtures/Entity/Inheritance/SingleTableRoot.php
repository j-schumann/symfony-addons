<?php

namespace Vrok\SymfonyAddons\Tests\Fixtures\Entity\Inheritance;

use Doctrine\ORM\Mapping as ORM;

/**
 * With SINGLE_TABLE inheritance all children share the table of the root, so only the root owns the
 * auto-increment column.
 */
#[ORM\DiscriminatorColumn(
    name: 'discr',
    type: 'string',
    length: 16
)]
#[ORM\DiscriminatorMap([
    'root'   => SingleTableRoot::class,
    'childA' => SingleTableChildA::class,
    'childB' => SingleTableChildB::class,
])]
#[ORM\Entity]
#[ORM\InheritanceType('SINGLE_TABLE')]
class SingleTableRoot
{
    #[ORM\Column]
    #[ORM\GeneratedValue]
    #[ORM\Id]
    public ?int $id = null;
}
