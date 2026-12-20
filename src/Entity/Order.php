<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\OrderRepository;
use App\Util\Money;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

#[ORM\Entity(repositoryClass: OrderRepository::class)]
#[ORM\Table(name: '`order`')]
#[ORM\HasLifecycleCallbacks]
class Order
{
    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'IDENTITY')]
    #[ORM\Column(type: Types::INTEGER)]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Customer::class, inversedBy: 'orders')]
    #[ORM\JoinColumn(name: 'customer_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    #[Assert\NotNull(message: 'Выберите покупателя.')]
    private ?Customer $customer = null;

    #[ORM\Column(name: 'created_at', type: Types::DATETIME_MUTABLE)]
    #[Assert\NotNull(message: 'Укажите дату заказа.')]
    private \DateTime $createdAt;

    #[ORM\Column(name: 'total_amount', type: Types::DECIMAL, precision: 10, scale: 2, options: ['default' => '0.00'])]
    private string $totalAmount = '0.00';

    /** @var Collection<int, OrderBook> */
    #[ORM\OneToMany(targetEntity: OrderBook::class, mappedBy: 'order', cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[Assert\Valid]
    #[Assert\Count(min: 1, minMessage: 'Заказ должен содержать хотя бы одну книгу.')]
    private Collection $items;

    public function __construct()
    {
        $this->createdAt = new \DateTime();
        $this->items = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getCustomer(): ?Customer
    {
        return $this->customer;
    }

    public function setCustomer(?Customer $customer): static
    {
        if ($this->customer !== null && $this->customer !== $customer) {
            $this->customer->removeOrder($this);
        }

        $this->customer = $customer;

        if ($customer !== null && !$customer->getOrders()->contains($this)) {
            $customer->getOrders()->add($this);
        }

        return $this;
    }

    public function getCreatedAt(): \DateTime
    {
        return $this->createdAt;
    }

    public function setCreatedAt(\DateTime $createdAt): static
    {
        $this->createdAt = $createdAt;

        return $this;
    }

    public function getTotalAmount(): string
    {
        return $this->totalAmount;
    }

    public function setTotalAmount(string $totalAmount): static
    {
        $this->totalAmount = Money::normalize($totalAmount);

        return $this;
    }

    /**
     * Позиции заказа.
     *
     * @return Collection<int, OrderBook>
     */
    public function getItems(): Collection
    {
        return $this->items;
    }

    public function addItem(OrderBook $item): static
    {
        if (!$this->items->contains($item)) {
            $this->items->add($item);
        }

        $item->setOrder($this);
        $this->recalculateTotal();

        return $this;
    }

    public function removeItem(OrderBook $item): static
    {
        $this->items->removeElement($item);
        $this->recalculateTotal();

        return $this;
    }

    /**
     * Пересчитывает total_amount = SUM(book.price * quantity) по текущим позициям.
     */
    public function recalculateTotal(): void
    {
        $cents = 0;

        foreach ($this->items as $item) {
            $book = $item->getBook();

            if ($book !== null) {
                $cents += Money::toCents($book->getPrice()) * $item->getQuantity();
            }
        }

        $this->totalAmount = Money::fromCents($cents);
    }

    #[ORM\PrePersist]
    #[ORM\PreUpdate]
    public function updateTotalOnLifecycleEvent(): void
    {
        $this->recalculateTotal();
    }

    #[Assert\Callback]
    public function validateUniqueBooks(ExecutionContextInterface $context): void
    {
        $seen = [];

        foreach ($this->items as $item) {
            $book = $item->getBook();

            if ($book === null || $book->getId() === null) {
                continue;
            }

            if (isset($seen[$book->getId()])) {
                $context->buildViolation('Книга «{{ title }}» уже добавлена в заказ — измените количество вместо повторного добавления.')
                    ->setParameter('{{ title }}', $book->getTitle())
                    ->atPath('items')
                    ->addViolation();
                continue;
            }

            $seen[$book->getId()] = true;
        }
    }
}
