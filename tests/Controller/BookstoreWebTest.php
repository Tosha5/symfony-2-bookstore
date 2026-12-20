<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Book;
use App\Entity\Customer;
use App\Entity\Order;
use App\Entity\OrderBook;
use App\Tests\Support\DatabaseTestTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;

final class BookstoreWebTest extends WebTestCase
{
    use DatabaseTestTrait;

    private KernelBrowser $client;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->em = $this->client->getContainer()->get(EntityManagerInterface::class);
        $this->resetDatabase($this->em);
    }

    public function testHomeAndReportPagesShowCorrectData(): void
    {
        [$anna, $ivan, $bookA, $bookB] = $this->createSampleData();

        $this->client->request('GET', '/');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Учёт книжного магазина');

        // Отчёт 4.1 на странице покупателей
        $crawler = $this->client->request('GET', '/customers');
        self::assertResponseIsSuccessful();
        $rows = $crawler->filter('table tbody tr');
        self::assertCount(2, $rows);
        self::assertStringContainsString('Анна', $rows->eq(0)->text());
        self::assertSame('1', trim($rows->eq(0)->filter('.badge')->text()));
        self::assertStringContainsString('Иван', $rows->eq(1)->text());
        self::assertSame('0', trim($rows->eq(1)->filter('.badge')->text()));

        // Отчёт 4.2 на странице заказов
        $this->client->request('GET', '/orders');
        self::assertResponseIsSuccessful();
        $content = (string) $this->client->getResponse()->getContent();
        self::assertStringContainsString('Анна Смирнова', $content);
        self::assertStringContainsString('Книга А', $content);
        self::assertStringContainsString('450.00', $content);

        // Отчёт 4.3
        $this->client->request('GET', '/reports/top-customers');
        self::assertResponseIsSuccessful();
        $content = (string) $this->client->getResponse()->getContent();
        self::assertStringContainsString('Анна Смирнова', $content);
        self::assertStringContainsString('450.00', $content);
        self::assertStringNotContainsString('Иван Петров', $content);

        // Отчёт 4.4
        $this->client->request('GET', '/reports/average-order');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.stat-value', '450.00');

        // Отчёт 4.5
        $this->client->request('GET', '/reports/most-expensive-book');
        self::assertResponseIsSuccessful();
        $content = (string) $this->client->getResponse()->getContent();
        self::assertStringContainsString('Книга Б', $content);
        self::assertStringContainsString('250.00', $content);
    }

    public function testApiRoutesAreNotAvailable(): void
    {
        $routes = [
            '/api/customers-with-order-count',
            '/api/orders-with-total',
            '/api/top-3-customers',
            '/api/average-order-amount',
            '/api/most-expensive-book',
        ];

        foreach ($routes as $route) {
            $this->client->request('GET', $route);
            self::assertResponseStatusCodeSame(404);
            self::assertResponseHeaderNotSame('Content-Type', 'application/json');
        }
    }

    public function testEmptyDatabaseReports(): void
    {
        $this->client->request('GET', '/customers');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Покупателей пока нет.');

        $this->client->request('GET', '/orders');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Заказов пока нет.');

        $this->client->request('GET', '/reports/top-customers');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Заказов пока нет — нет данных для отчёта.');

        $this->client->request('GET', '/reports/average-order');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.stat-value', '0.00');

        $this->client->request('GET', '/reports/most-expensive-book');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Книг пока нет — нет данных для отчёта.');
    }

    public function testCreateCustomerAndBookViaFormsWithValidation(): void
    {
        // Покупатель: успешное создание
        $crawler = $this->client->request('GET', '/customers/new');
        self::assertResponseIsSuccessful();
        $form = $crawler->selectButton('Сохранить')->form([
            'customer[name]' => 'Новый Покупатель',
            'customer[email]' => 'new@example.com',
        ]);
        $this->client->submit($form);
        self::assertResponseRedirects('/customers');
        $this->client->followRedirect();
        self::assertSelectorTextContains('body', 'Новый Покупатель');
        self::assertSelectorTextContains('body', 'Покупатель успешно добавлен.');

        // Покупатель: невалидный email
        $crawler = $this->client->request('GET', '/customers/new');
        $form = $crawler->selectButton('Сохранить')->form([
            'customer[name]' => 'Плохой Email',
            'customer[email]' => 'not-an-email',
        ]);
        $this->client->submit($form);
        self::assertSelectorTextContains('body', 'Укажите корректный email.');

        // Книга: успешное создание
        $crawler = $this->client->request('GET', '/books/new');
        self::assertResponseIsSuccessful();
        $form = $crawler->selectButton('Сохранить')->form([
            'book[title]' => 'PHP в действии',
            'book[price]' => '123.45',
        ]);
        $this->client->submit($form);
        self::assertResponseRedirects('/books');
        $this->client->followRedirect();
        self::assertSelectorTextContains('body', 'PHP в действии');
        self::assertSelectorTextContains('body', '123.45');

        // Книга: отрицательная цена
        $crawler = $this->client->request('GET', '/books/new');
        $form = $crawler->selectButton('Сохранить')->form([
            'book[title]' => 'Бесплатная',
            'book[price]' => '-10',
        ]);
        $this->client->submit($form);
        self::assertSelectorTextContains('body', 'Цена не может быть отрицательной.');

        // Проверяем, что в БД ровно один покупатель и одна книга
        $connection = $this->em->getConnection();
        self::assertSame(1, (int) $connection->fetchOne('SELECT COUNT(*) FROM customer'));
        self::assertSame(1, (int) $connection->fetchOne('SELECT COUNT(*) FROM book'));
    }

    public function testCreateOrderViaFormWithCollection(): void
    {
        $bookA = $this->createBook('Книга А', '100.00');
        $bookB = $this->createBook('Книга Б', '50.00');
        $customer = $this->createCustomer('Анна', 'anna@example.com');
        $this->em->flush();

        $crawler = $this->client->request('GET', '/orders/new');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('data-prototype', (string) $this->client->getResponse()->getContent());
        $token = $this->formToken($crawler, 'input[name="order[_token]"]');

        // Валидация: заказ без книг
        $this->client->request('POST', '/orders/new', [
            'order' => [
                'customer' => (string) $customer->getId(),
                '_token' => $token,
            ],
        ]);
        self::assertSelectorTextContains('body', 'хотя бы одну книгу');

        // Валидация: одна и та же книга дважды
        $this->client->request('POST', '/orders/new', [
            'order' => [
                'customer' => (string) $customer->getId(),
                'items' => [
                    0 => ['book' => (string) $bookA->getId(), 'quantity' => '1'],
                    1 => ['book' => (string) $bookA->getId(), 'quantity' => '2'],
                ],
                '_token' => $token,
            ],
        ]);
        self::assertSelectorTextContains('body', 'уже добавлена в заказ');

        // Успешное создание: 100.00 * 2 + 50.00 * 1 = 250.00
        $this->client->request('POST', '/orders/new', [
            'order' => [
                'customer' => (string) $customer->getId(),
                'items' => [
                    0 => ['book' => (string) $bookA->getId(), 'quantity' => '2'],
                    1 => ['book' => (string) $bookB->getId(), 'quantity' => '1'],
                ],
                '_token' => $token,
            ],
        ]);
        self::assertResponseRedirects('/orders');
        $this->client->followRedirect();
        self::assertSelectorTextContains('body', 'Заказ успешно создан.');
        self::assertSelectorTextContains('body', '250.00');

        $this->client->request('GET', '/orders');
        self::assertResponseIsSuccessful();
        $content = (string) $this->client->getResponse()->getContent();
        self::assertStringContainsString('Книга А', $content);
        self::assertStringContainsString('Книга Б', $content);
        self::assertStringContainsString('250.00', $content);

        $orders = $this->em->getRepository(Order::class)->findAll();
        self::assertCount(1, $orders);
        self::assertSame('250.00', $orders[0]->getTotalAmount());
        self::assertCount(2, $orders[0]->getItems());
    }

    public function testEditOrderRecalculatesTotalAndHandlesItems(): void
    {
        $bookA = $this->createBook('Книга А', '100.00');
        $bookB = $this->createBook('Книга Б', '50.00');
        $customer = $this->createCustomer('Анна', 'anna@example.com');

        $order = (new Order())->setCustomer($customer);
        $order->addItem(new OrderBook($bookA, 1));
        $this->em->persist($order);
        $this->em->flush();
        $orderId = (int) $order->getId();

        self::assertSame('100.00', $order->getTotalAmount());

        // 1) Увеличиваем количество существующей книги и добавляем новую: 100*3 + 50*2 = 400.00
        $crawler = $this->client->request('GET', '/orders/' . $orderId . '/edit');
        self::assertResponseIsSuccessful();
        $token = $this->formToken($crawler, 'input[name="order[_token]"]');
        $indexA = $this->itemIndexByBookId($crawler, (int) $bookA->getId());
        self::assertNotNull($indexA);
        self::assertNotNull($crawler->filter('select[name="order[items][' . $indexA . '][book]"]')->attr('disabled'));

        $this->client->request('POST', '/orders/' . $orderId . '/edit', [
            'order' => [
                'customer' => (string) $customer->getId(),
                'items' => [
                    $indexA => ['quantity' => '3'],
                    99 => ['book' => (string) $bookB->getId(), 'quantity' => '2'],
                ],
                '_token' => $token,
            ],
        ]);
        self::assertResponseRedirects('/orders');
        $this->client->followRedirect();
        self::assertSelectorTextContains('body', 'Заказ обновлён.');

        $this->client->request('GET', '/orders');
        self::assertResponseIsSuccessful();
        $content = (string) $this->client->getResponse()->getContent();
        self::assertStringContainsString('400.00', $content);
        self::assertStringContainsString('Книга А', $content);
        self::assertStringContainsString('Книга Б', $content);

        // 2) Удаляем позицию с книгой А, оставляя только книгу Б (50*2 = 100.00)
        $crawler = $this->client->request('GET', '/orders/' . $orderId . '/edit');
        $token = $this->formToken($crawler, 'input[name="order[_token]"]');
        $indexB = $this->itemIndexByBookId($crawler, (int) $bookB->getId());
        self::assertNotNull($indexB);

        $this->client->request('POST', '/orders/' . $orderId . '/edit', [
            'order' => [
                'customer' => (string) $customer->getId(),
                'items' => [
                    $indexB => ['quantity' => '2'],
                ],
                '_token' => $token,
            ],
        ]);
        self::assertResponseRedirects('/orders');

        $this->client->request('GET', '/orders');
        self::assertResponseIsSuccessful();
        $content = (string) $this->client->getResponse()->getContent();
        self::assertStringContainsString('100.00', $content);
        self::assertStringContainsString('Книга Б', $content);
        self::assertStringNotContainsString('Книга А', $content);

        $connection = $this->em->getConnection();
        self::assertSame(1, (int) $connection->fetchOne('SELECT COUNT(*) FROM order_book'));
    }

    public function testDeleteCustomerCascadesOrders(): void
    {
        $this->createSampleData();

        $crawler = $this->client->request('GET', '/customers');
        // Удаляем Анну (у неё есть заказ)
        $deleteForm = $crawler->filter('form[action$="/delete"]')->first();
        $action = (string) $deleteForm->attr('action');
        $token = $this->formToken($crawler, 'form[action="' . $action . '"] input[name="_token"]');

        // Неверный CSRF-токен не удаляет покупателя
        $this->client->request('POST', $action, ['_token' => 'wrong-token']);
        self::assertResponseRedirects('/customers');
        $this->client->followRedirect();
        self::assertSelectorTextContains('body', 'Неверный CSRF-токен');
        self::assertCount(2, $this->client->getCrawler()->filter('table tbody tr'));

        // Верный CSRF-токен удаляет покупателя и его заказ
        $this->client->request('POST', $action, ['_token' => $token]);
        self::assertResponseRedirects('/customers');
        $this->client->followRedirect();
        self::assertSelectorTextContains('body', 'Покупатель и все его заказы удалены.');
        self::assertCount(1, $this->client->getCrawler()->filter('table tbody tr'));

        $this->client->request('GET', '/orders');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Заказов пока нет.');

        $connection = $this->em->getConnection();
        self::assertSame(0, (int) $connection->fetchOne('SELECT COUNT(*) FROM `order`'));
        self::assertSame(0, (int) $connection->fetchOne('SELECT COUNT(*) FROM order_book'));
    }

    public function testDeleteBookRemovesItFromOrdersAndRecalculatesTotal(): void
    {
        $bookA = $this->createBook('Книга А', '100.00');
        $bookB = $this->createBook('Книга Б', '200.00');
        $customer = $this->createCustomer('Анна', 'anna@example.com');

        $order = (new Order())->setCustomer($customer);
        $order->addItem(new OrderBook($bookA, 1));
        $order->addItem(new OrderBook($bookB, 1));
        $this->em->persist($order);
        $this->em->flush();
        self::assertSame('300.00', $order->getTotalAmount());

        $crawler = $this->client->request('GET', '/books');
        $action = '/books/' . $bookA->getId() . '/delete';
        $token = $this->formToken($crawler, 'form[action="' . $action . '"] input[name="_token"]');

        $this->client->request('POST', $action, ['_token' => $token]);
        self::assertResponseRedirects('/books');
        $this->client->followRedirect();
        self::assertSelectorTextContains('body', 'Книга удалена.');

        $this->client->request('GET', '/orders');
        self::assertResponseIsSuccessful();
        $content = (string) $this->client->getResponse()->getContent();
        self::assertStringContainsString('200.00', $content);
        self::assertStringContainsString('Книга Б', $content);
        self::assertStringNotContainsString('Книга А', $content);

        $this->client->request('GET', '/books');
        self::assertStringNotContainsString('Книга А', (string) $this->client->getResponse()->getContent());
        self::assertStringContainsString('Книга Б', (string) $this->client->getResponse()->getContent());
    }

    /**
     * @return array{0: Customer, 1: Customer, 2: Book, 3: Book}
     */
    private function createSampleData(): array
    {
        $anna = $this->createCustomer('Анна Смирнова', 'anna@example.com');
        $ivan = $this->createCustomer('Иван Петров', 'ivan@example.com');
        $bookA = $this->createBook('Книга А', '100.00');
        $bookB = $this->createBook('Книга Б', '250.00');

        $order = (new Order())->setCustomer($anna);
        $order->addItem(new OrderBook($bookA, 2));
        $order->addItem(new OrderBook($bookB, 1));
        $this->em->persist($order);

        $this->em->flush();

        return [$anna, $ivan, $bookA, $bookB];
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

    private function formToken(Crawler $crawler, string $selector): string
    {
        $node = $crawler->filter($selector);
        self::assertGreaterThan(0, $node->count(), sprintf('Не найден элемент %s', $selector));

        return (string) $node->first()->attr('value');
    }

    private function itemIndexByBookId(Crawler $crawler, int $bookId): ?int
    {
        $indexes = $crawler->filter('.order-item')->each(static function (Crawler $item) use ($bookId): ?int {
            $selected = $item->filter('select option[selected]');

            if (1 !== $selected->count() || (string) $selected->attr('value') !== (string) $bookId) {
                return null;
            }

            $name = (string) $item->filter('input[type="number"]')->attr('name');
            if (preg_match('/\[items\]\[(\d+)\]\[quantity\]/', $name, $m)) {
                return (int) $m[1];
            }

            return null;
        });

        foreach ($indexes as $index) {
            if ($index !== null) {
                return $index;
            }
        }

        return null;
    }
}
