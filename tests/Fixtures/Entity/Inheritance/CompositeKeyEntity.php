<?php

namespace Vrok\SymfonyAddons\Tests\Fixtures\Entity\Inheritance;

use Doctrine\ORM\Mapping as ORM;

/**
 * An entity with a composite primary key cannot have an auto-increment column.
 */
#[ORM\Entity]
class CompositeKeyEntity
{
    #[ORM\Column(length: 32)]
    #[ORM\Id]
    public string $keyPartOne = '';

    #[ORM\Column(length: 32)]
    #[ORM\Id]
    public string $keyPartTwo = '';
}
