<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\BookRepository;
use App\Util\Money;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: BookRepository::class)]
#[ORM\Table(name: 'book')]
class Book
{
    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'IDENTITY')]
    #[ORM\Column(type: Types::INTEGER)]
    private ?int $id = null;

    #[ORM\Column(type: Types::STRING, length: 255)]
    #[Assert\NotBlank(message: 'Укажите название книги.')]
    #[Assert\Length(max: 255, maxMessage: 'Название не должно превышать {{ limit }} символов.')]
    private string $title = '';

    #[ORM\Column(type: Types::DECIMAL, precision: 10, scale: 2)]
    #[Assert\NotBlank(message: 'Укажите цену книги.')]
    #[Assert\PositiveOrZero(message: 'Цена не может быть отрицательной.')]
    #[Assert\Regex(
        pattern: '/^\d{1,8}(\.\d{1,2})?$/',
        message: 'Цена должна быть числом не больше 99 999 999.99 (до 2 знаков после запятой).'
    )]
    private string $price = '0.00';

    /** @var Collection<int, OrderBook> */
    #[ORM\OneToMany(targetEntity: OrderBook::class, mappedBy: 'book')]
    private Collection $orderBooks;

    public function __construct()
    {
        $this->orderBooks = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function setTitle(string $title): static
    {
        $this->title = $title;

        return $this;
    }

    public function getPrice(): string
    {
        return $this->price;
    }

    public function setPrice(string $price): static
    {
        $this->price = $price;

        return $this;
    }

    /** @return Collection<int, OrderBook> */
    public function getOrderBooks(): Collection
    {
        return $this->orderBooks;
    }

    public function getSubtotalForQuantity(int $quantity): string
    {
        return Money::fromCents(Money::toCents($this->price) * $quantity);
    }
}
