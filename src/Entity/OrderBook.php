<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Позиция заказа (промежуточная таблица order_book с количеством).
 *
 * Составной первичный ключ: (order_id, book_id).
 */
#[ORM\Entity]
#[ORM\Table(name: 'order_book')]
class OrderBook
{
    #[ORM\Id]
    #[ORM\ManyToOne(targetEntity: Order::class, inversedBy: 'items')]
    #[ORM\JoinColumn(name: 'order_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private ?Order $order = null;

    #[ORM\Id]
    #[ORM\ManyToOne(targetEntity: Book::class, inversedBy: 'orderBooks')]
    #[ORM\JoinColumn(name: 'book_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    #[Assert\NotNull(message: 'Выберите книгу.')]
    private ?Book $book = null;

    #[ORM\Column(type: Types::INTEGER, options: ['default' => 1])]
    #[Assert\NotNull(message: 'Укажите количество.')]
    #[Assert\Positive(message: 'Количество должно быть не меньше 1.')]
    private int $quantity = 1;

    public function __construct(?Book $book = null, int $quantity = 1)
    {
        $this->book = $book;
        $this->quantity = $quantity;
    }

    public function getOrder(): ?Order
    {
        return $this->order;
    }

    public function setOrder(?Order $order): static
    {
        $this->order = $order;

        return $this;
    }

    public function getBook(): ?Book
    {
        return $this->book;
    }

    public function setBook(?Book $book): static
    {
        $this->book = $book;

        return $this;
    }

    public function getQuantity(): int
    {
        return $this->quantity;
    }

    public function setQuantity(int $quantity): static
    {
        $this->quantity = $quantity;
        $this->order?->recalculateTotal();

        return $this;
    }

    public function getSubtotal(): string
    {
        $book = $this->getBook();

        return $book === null ? '0.00' : $book->getSubtotalForQuantity($this->quantity);
    }
}
