<?php

namespace Vrok\SymfonyAddons\Tests\Fixtures\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
class Child
{
    #[ORM\Column]
    #[ORM\GeneratedValue]
    #[ORM\Id]
    public ?int $id = null;

    /**
     * @var array<mixed>
     */
    #[ORM\Column(type: Types::JSONB)]
    public array $jsonColumn = [];

    #[ORM\Column]
    public string $varcharColumn = '';

    #[ORM\JoinColumn(onDelete: 'CASCADE')]
    #[ORM\ManyToOne(inversedBy: 'children')]
    public ?TestEntity $testEntity = null;
}
