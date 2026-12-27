<?php

namespace Vrok\SymfonyAddons\Tests\Fixtures\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
class CircularEntityB
{
    #[ORM\Column]
    #[ORM\GeneratedValue]
    #[ORM\Id]
    public ?int $id = null;

    #[ORM\ManyToOne]
    public ?CircularEntityA $counterpart = null;
}
