<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\Book;
use App\Entity\Customer;
use App\Entity\Order;
use App\Entity\OrderBook;
use App\Service\ReportService;
use App\Tests\Support\DatabaseTestTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class ReportServiceTest extends KernelTestCase
{
    use DatabaseTestTrait;

    private EntityManagerInterface $em;
    private ReportService $reportService;

    protected function setUp(): void
    {
        self::bootKernel();

        $container = static::getContainer();
        $this->em = $container->get(EntityManagerInterface::class);
        $this->reportService = $container->get(ReportService::class);

        $this->resetDatabase($this->em);
    }

    protected function tearDown(): void
    {
        $this->em->close();
        parent::tearDown();
    }

    public function testReport41CustomersWithOrderCountIncludesCustomersWithoutOrders(): void
    {
        $anna = $this->createCustomer('Анна', 'anna@test.local');
        $ivan = $this->createCustomer('Иван', 'ivan@test.local');
        $maria = $this->createCustomer('Мария', 'maria@test.local');
        $book = $this->createBook('Книга', '100.00');

        $this->createOrder($anna, [[$book, 1]]);
        $this->createOrder($anna, [[$book, 2]]);
        $this->createOrder($maria, [[$book, 1]]);
        $this->em->flush();
        $this->em->clear();

        $rows = $this->reportService->getCustomersWithOrderCount();

        self::assertCount(3, $rows);
        self::assertSame(['id', 'name', 'email', 'orders_count'], array_keys($rows[0]));
        self::assertSame(['Анна', 'Мария', 'Иван'], array_column($rows, 'name'));
        self::assertSame([2, 1, 0], array_column($rows, 'orders_count'));
        self::assertSame('ivan@test.local', $rows[2]['email']);
    }

    public function testReport42OrdersWithTotalAndAutomaticRecalculation(): void
    {
        $anna = $this->createCustomer('Анна', 'anna@test.local');
        $first = $this->createBook('Первая', '100.50');
        $second = $this->createBook('Вторая', '50.00');

        $order = $this->createOrder($anna, [[$first, 2], [$second, 1]]);
        $this->em->flush();
        $this->em->clear();

        $rows = $this->reportService->getOrdersWithTotal();

        self::assertCount(1, $rows);
        self::assertSame($order->getId(), $rows[0]['id']);
        self::assertSame('Анна', $rows[0]['customer']['name']);
        self::assertSame('251.00', $rows[0]['total_amount']);
        self::assertSame(['Первая', 'Вторая'], array_column($rows[0]['books'], 'title'));
        self::assertSame([2, 1], array_column($rows[0]['books'], 'quantity'));
        self::assertSame(['201.00', '50.00'], array_column($rows[0]['books'], 'subtotal'));

        // Изменение количества через сеттер позиции пересчитывает total_amount.
        $managedOrder = $this->em->find(Order::class, $order->getId());
        self::assertInstanceOf(Order::class, $managedOrder);

        foreach ($managedOrder->getItems() as $item) {
            if ($item->getBook()?->getTitle() === 'Первая') {
                $item->setQuantity(3);
            }
        }
        $this->em->flush();
        $this->em->clear();

        $reloaded = $this->em->find(Order::class, $order->getId());
        self::assertSame('351.50', $reloaded?->getTotalAmount());

        // Добавление новой позиции.
        $third = $this->createBook('Третья', '10.00');
        $reloaded = $this->em->find(Order::class, $order->getId());
        self::assertInstanceOf(Order::class, $reloaded);
        $reloaded->addItem(new OrderBook($third, 1));
        $this->em->flush();
        $this->em->clear();

        $reloaded = $this->em->find(Order::class, $order->getId());
        self::assertSame('361.50', $reloaded?->getTotalAmount());

        // Удаление позиции.
        self::assertInstanceOf(Order::class, $reloaded);
        foreach ($reloaded->getItems()->toArray() as $item) {
            if ($item->getBook()?->getTitle() === 'Вторая') {
                $reloaded->removeItem($item);
            }
        }
        $this->em->flush();
        $this->em->clear();

        $reloaded = $this->em->find(Order::class, $order->getId());
        self::assertSame('311.50', $reloaded?->getTotalAmount());
        self::assertCount(2, $reloaded?->getItems() ?? []);
    }

    public function testReport43Top3CustomersByTotalSpent(): void
    {
        $book = $this->createBook('Книга', '100.00');

        $first = $this->createCustomer('Анна', 'anna@test.local');
        $second = $this->createCustomer('Борис', 'boris@test.local');
        $third = $this->createCustomer('Вера', 'vera@test.local');
        $fourth = $this->createCustomer('Глеб', 'gleb@test.local');

        // Анна: 1000.00, Вера: 700.00, Борис: 500.00, Глеб: 100.00
        $this->createOrder($first, [[$book, 10]]);
        $this->createOrder($second, [[$book, 3]]);
        $this->createOrder($second, [[$book, 2]]);
        $this->createOrder($third, [[$book, 7]]);
        $this->createOrder($fourth, [[$book, 1]]);
        $this->em->flush();
        $this->em->clear();

        $top = $this->reportService->getTopCustomers(3);

        self::assertCount(3, $top);
        self::assertSame(['rank', 'name', 'total_spent'], array_keys($top[0]));
        self::assertSame([1, 2, 3], array_column($top, 'rank'));
        self::assertSame(['Анна', 'Вера', 'Борис'], array_column($top, 'name'));
        self::assertSame(['1000.00', '700.00', '500.00'], array_column($top, 'total_spent'));
    }

    public function testReport44AverageOrderAmount(): void
    {
        $customer = $this->createCustomer('Анна', 'anna@test.local');
        $first = $this->createBook('Первая', '100.00');
        $second = $this->createBook('Вторая', '125.25');

        // Суммы заказов: 100.00 и 250.50 → среднее 175.25.
        $this->createOrder($customer, [[$first, 1]]);
        $this->createOrder($customer, [[$second, 2]]);
        $this->em->flush();
        $this->em->clear();

        self::assertSame('175.25', $this->reportService->getAverageOrderAmount());
    }

    public function testReport44AverageOrderAmountWithoutOrdersIsZero(): void
    {
        self::assertSame('0.00', $this->reportService->getAverageOrderAmount());
    }

    public function testReport45MostExpensiveBooksReturnsAllBooksWithMaxPrice(): void
    {
        $this->createBook('Дешёвая', '500.00');
        $this->createBook('Дорогая 1', '1500.00');
        $this->createBook('Дорогая 2', '1500.00');
        $this->createBook('Средняя', '900.00');
        $this->em->flush();
        $this->em->clear();

        $books = $this->reportService->getMostExpensiveBooks();

        self::assertCount(2, $books);
        self::assertSame(['id', 'title', 'price'], array_keys($books[0]));
        self::assertSame(['Дорогая 1', 'Дорогая 2'], array_column($books, 'title'));
        self::assertSame(['1500.00', '1500.00'], array_column($books, 'price'));
    }

    public function testReport45MostExpensiveBooksWithoutBooksIsEmpty(): void
    {
        self::assertSame([], $this->reportService->getMostExpensiveBooks());
    }

    private function createCustomer(string $name, string $email): Customer
    {
        $customer = (new Customer())->setName($name)->setEmail($email);
        $this->em->persist($customer);

        return $customer;
    }

    private function createBook(string $title, string $price): Book
    {
        $book = (new Book())->setTitle($title)->setPrice($price);
        $this->em->persist($book);

        return $book;
    }

    /**
     * @param list<array{0: Book, 1: int}> $items
     */
    private function createOrder(Customer $customer, array $items): Order
    {
        $order = (new Order())->setCustomer($customer);

        foreach ($items as [$book, $quantity]) {
            $order->addItem(new OrderBook($book, $quantity));
        }

        $this->em->persist($order);

        return $order;
    }
}
