<?php

namespace Vrok\SymfonyAddons\Tests\Fixtures\Entity\Inheritance;

use Doctrine\ORM\Mapping as ORM;

/**
 * Two tables that reference each other cannot be emptied by ordering the tables, which is why the
 * foreign key checks are disabled for the purge.
 */
#[ORM\Entity]
class CircularEntityA
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public ?int $id = null;

    #[ORM\ManyToOne]
    public ?CircularEntityB $counterpart = null;
}
