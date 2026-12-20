<?php

declare(strict_types=1);

namespace App\DataFixtures;

use App\Entity\Book;
use App\Entity\Customer;
use App\Entity\Order;
use App\Entity\OrderBook;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;

final class AppFixtures extends Fixture
{
    public function load(ObjectManager $manager): void
    {
        $anna = (new Customer())->setName('Анна Смирнова')->setEmail('anna@example.com');
        $ivan = (new Customer())->setName('Иван Петров')->setEmail('ivan@example.com');
        $maria = (new Customer())->setName('Мария Козлова')->setEmail('maria@example.com');
        $dmitry = (new Customer())->setName('Дмитрий Волков')->setEmail('dmitry@example.com');
        $elena = (new Customer())->setName('Елена Морозова')->setEmail('elena@example.com');

        foreach ([$anna, $ivan, $maria, $dmitry, $elena] as $customer) {
            $manager->persist($customer);
        }

        $master = (new Book())->setTitle('Мастер и Маргарита')->setPrice('890.00');
        $crime = (new Book())->setTitle('Преступление и наказание')->setPrice('650.00');
        $warAndPeace = (new Book())->setTitle('Война и мир')->setPrice('1490.00');
        $quietDon = (new Book())->setTitle('Тихий Дон')->setPrice('1490.00');
        $dogHeart = (new Book())->setTitle('Собачье сердце')->setPrice('420.00');
        $roadside = (new Book())->setTitle('Пикник на обочине')->setPrice('540.00');
        $nineteenEightyFour = (new Book())->setTitle('1984')->setPrice('510.00');

        foreach ([$master, $crime, $warAndPeace, $quietDon, $dogHeart, $roadside, $nineteenEightyFour] as $book) {
            $manager->persist($book);
        }

        // Заказ 1: Анна — 890.00 * 1 + 420.00 * 2 = 1730.00
        $order1 = $this->createOrder($manager, $anna, '-10 days');
        $order1->addItem(new OrderBook($master, 1));
        $order1->addItem(new OrderBook($dogHeart, 2));

        // Заказ 2: Анна — 1490.00 * 1 = 1490.00
        $order2 = $this->createOrder($manager, $anna, '-7 days');
        $order2->addItem(new OrderBook($warAndPeace, 1));

        // Заказ 3: Иван — 650.00 * 2 + 540.00 * 1 = 1840.00
        $order3 = $this->createOrder($manager, $ivan, '-5 days');
        $order3->addItem(new OrderBook($crime, 2));
        $order3->addItem(new OrderBook($roadside, 1));

        // Заказ 4: Мария — 1490.00 * 1 + 510.00 * 2 = 2510.00
        $order4 = $this->createOrder($manager, $maria, '-3 days');
        $order4->addItem(new OrderBook($quietDon, 1));
        $order4->addItem(new OrderBook($nineteenEightyFour, 2));

        // Заказ 5: Иван — 420.00 * 1 = 420.00
        $order5 = $this->createOrder($manager, $ivan, '-1 day');
        $order5->addItem(new OrderBook($dogHeart, 1));

        $manager->flush();
    }

    private function createOrder(ObjectManager $manager, Customer $customer, string $relativeDate): Order
    {
        $order = (new Order())
            ->setCustomer($customer)
            ->setCreatedAt(new \DateTime($relativeDate));

        $manager->persist($order);

        return $order;
    }
}
