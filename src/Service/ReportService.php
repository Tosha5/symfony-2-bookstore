<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Book;
use App\Entity\Customer;
use App\Entity\Order;
use App\Util\Money;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Аналитические отчёты книжного магазина (DQL / QueryBuilder).
 */
final class ReportService
{
    public function __construct(
        private readonly EntityManagerInterface $em,
    ) {
    }

    /**
     * Отчёт 4.1: покупатели и количество их заказов (включая покупателей без заказов).
     *
     * @return list<array{id: int, name: string, email: string, orders_count: int}>
     */
    public function getCustomersWithOrderCount(): array
    {
        $rows = $this->em->createQueryBuilder()
            ->select('c.id AS id, c.name AS name, c.email AS email, COUNT(o.id) AS orders_count')
            ->from(Customer::class, 'c')
            ->leftJoin('c.orders', 'o')
            ->groupBy('c.id, c.name, c.email')
            ->orderBy('orders_count', 'DESC')
            ->addOrderBy('c.name', 'ASC')
            ->getQuery()
            ->getArrayResult();

        return array_map(
            static fn (array $row): array => [
                'id' => (int) $row['id'],
                'name' => (string) $row['name'],
                'email' => (string) $row['email'],
                'orders_count' => (int) $row['orders_count'],
            ],
            $rows,
        );
    }

    /**
     * Отчёт 4.2: заказы с составом и итоговой суммой.
     *
     * @return list<array{
     *     id: int,
     *     customer: array{id: int, name: string, email: string},
     *     created_at: string,
     *     books: list<array{book_id: int, title: string, price: string, quantity: int, subtotal: string}>,
     *     total_amount: string
     * }>
     */
    public function getOrdersWithTotal(): array
    {
        /** @var list<Order> $orders */
        $orders = $this->em->createQueryBuilder()
            ->select('o, c, i, b')
            ->from(Order::class, 'o')
            ->innerJoin('o.customer', 'c')
            ->leftJoin('o.items', 'i')
            ->leftJoin('i.book', 'b')
            ->orderBy('o.createdAt', 'DESC')
            ->addOrderBy('o.id', 'DESC')
            ->getQuery()
            ->getResult();

        return array_map(static function (Order $order): array {
            $customer = $order->getCustomer();
            $books = [];

            foreach ($order->getItems() as $item) {
                $book = $item->getBook();

                if ($book === null) {
                    continue;
                }

                $books[] = [
                    'book_id' => (int) $book->getId(),
                    'title' => $book->getTitle(),
                    'price' => Money::normalize($book->getPrice()),
                    'quantity' => $item->getQuantity(),
                    'subtotal' => $item->getSubtotal(),
                ];
            }

            return [
                'id' => (int) $order->getId(),
                'customer' => [
                    'id' => (int) $customer?->getId(),
                    'name' => (string) $customer?->getName(),
                    'email' => (string) $customer?->getEmail(),
                ],
                'created_at' => $order->getCreatedAt()->format(\DateTimeInterface::ATOM),
                'books' => $books,
                'total_amount' => Money::normalize($order->getTotalAmount()),
            ];
        }, $orders);
    }

    /**
     * Отчёт 4.3: топ-3 покупателя по суммарной сумме покупок.
     *
     * @return list<array{rank: int, name: string, total_spent: string}>
     */
    public function getTopCustomers(int $limit = 3): array
    {
        $rows = $this->em->createQueryBuilder()
            ->select('c.id AS id, c.name AS name, SUM(b.price * i.quantity) AS total_spent')
            ->from(Customer::class, 'c')
            ->innerJoin('c.orders', 'o')
            ->innerJoin('o.items', 'i')
            ->innerJoin('i.book', 'b')
            ->groupBy('c.id, c.name')
            ->orderBy('total_spent', 'DESC')
            ->addOrderBy('c.id', 'ASC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getArrayResult();

        $result = [];
        $rank = 1;

        foreach ($rows as $row) {
            $result[] = [
                'rank' => $rank++,
                'name' => (string) $row['name'],
                'total_spent' => Money::normalize((string) $row['total_spent']),
            ];
        }

        return $result;
    }

    /**
     * Отчёт 4.4: средняя сумма заказа (строка с 2 знаками, "0.00" если заказов нет).
     */
    public function getAverageOrderAmount(): string
    {
        $average = $this->em->createQueryBuilder()
            ->select('AVG(o.totalAmount)')
            ->from(Order::class, 'o')
            ->getQuery()
            ->getSingleScalarResult();

        if ($average === null || $average === '') {
            return '0.00';
        }

        return Money::fromCents((int) round((float) $average * 100));
    }

    /**
     * Отчёт 4.5: самая дорогая книга (все книги с максимальной ценой).
     *
     * @return list<array{id: int, title: string, price: string}>
     */
    public function getMostExpensiveBooks(): array
    {
        /** @var list<Book> $books */
        $books = $this->em->createQueryBuilder()
            ->select('b')
            ->from(Book::class, 'b')
            ->where('b.price = (SELECT MAX(b2.price) FROM ' . Book::class . ' b2)')
            ->orderBy('b.title', 'ASC')
            ->getQuery()
            ->getResult();

        return array_map(
            static fn (Book $book): array => [
                'id' => (int) $book->getId(),
                'title' => $book->getTitle(),
                'price' => Money::normalize($book->getPrice()),
            ],
            $books,
        );
    }
}
