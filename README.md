# Учебный сайт «Книжный магазин» (Symfony 6.4 LTS)

Веб-приложение для учёта книжного магазина: покупатели, книги, заказы и пять аналитических отчётов.

## Стек

- PHP 8.1+ (проверено на PHP 8.5)
- Symfony 6.4.x (LTS)
- Doctrine ORM 3 + Migrations + Fixtures
- MariaDB (MySQL-совместимая; драйвер `pdo_mysql`)
- Twig, Symfony Forms, Symfony Validator, CSRF-защита
- PHPUnit 13 (тесты отчётов и веб-интерфейса)

## Быстрый старт

```bash
# 1. Зависимости
composer install

# 2. База данных.
#    В проекте настроен отдельный локальный экземпляр MariaDB на 127.0.0.1:3307
#    (данные в ~/.local/share/tosha-mysql), чтобы не трогать системный MySQL:
bash scripts/start-db.sh

#    Можно использовать свой MySQL/MariaDB — тогда поправьте DATABASE_URL в .env
#    (и создайте БД bookstore + bookstore_test для тестов).

# 3. Схема БД и демо-данные
php bin/console doctrine:migrations:migrate --no-interaction
php bin/console doctrine:fixtures:load --no-interaction

# 4. Запуск
php -S 127.0.0.1:8000 -t public
# или symfony server:start
```

Приложение: http://127.0.0.1:8000

Остановить локальную MariaDB:
```bash
mariadb-admin --no-defaults --socket="$HOME/.local/share/tosha-mysql/run/mysqld.sock" -uroot shutdown
```

## Тесты

```bash
php bin/phpunit            # все тесты (использует БД bookstore_test)
php bin/phpunit tests/Service/ReportServiceTest.php
```

- `tests/Service/ReportServiceTest.php` — минимум по одному тесту на каждый отчёт (4.1–4.5), включая
  автоматический пересчёт `total_amount` при изменении состава заказа.
- `tests/Controller/BookstoreWebTest.php` — функциональные тесты: страницы отчётов, JSON API,
  создание/редактирование/удаление через формы, каскадное удаление, валидация, CSRF.

## Маршруты

### Веб-страницы

| Маршрут | Назначение |
|---|---|
| `/` | Главная со ссылками на отчёты и справочники |
| `/customers` | Список покупателей + кол-во заказов (отчёт 4.1), CRUD |
| `/customers/new`, `/customers/{id}/edit`, `POST /customers/{id}/delete` | Формы покупателя |
| `/books` | CRUD книг |
| `/books/new`, `/books/{id}/edit`, `POST /books/{id}/delete` | Формы книги |
| `/orders` | Список заказов с составом и суммой (отчёт 4.2), CRUD |
| `/orders/new`, `/orders/{id}/edit`, `POST /orders/{id}/delete` | Формы заказа |
| `/reports/top-customers` | Топ-3 покупателя по сумме покупок (4.3) |
| `/reports/average-order` | Средняя сумма заказа (4.4) |
| `/reports/most-expensive-book` | Самая дорогая книга (4.5) |

### JSON API

| Метод | Маршрут | Ответ |
|---|---|---|
| GET | `/api/customers-with-order-count` | `[{id, name, email, orders_count}]` |
| GET | `/api/orders-with-total` | `[{id, customer: {id, name, email}, created_at, books: [{book_id, title, price, quantity, subtotal}], total_amount}]` |
| GET | `/api/top-3-customers` | `[{rank, name, total_spent}]` |
| GET | `/api/average-order-amount` | `{average: "1234.56"}` |
| GET | `/api/most-expensive-book` | `[{id, title, price}]` |

## Модель данных

- **customer**: `id`, `name` VARCHAR(255) NOT NULL, `email` VARCHAR(255) NOT NULL UNIQUE.
- **book**: `id`, `title` VARCHAR(255) NOT NULL, `price` DECIMAL(10,2) NOT NULL (>= 0).
- **`order`** (имя таблицы экранируется, т.к. `ORDER` — ключевое слово SQL): `id`,
  `customer_id` FK → `customer.id` ON DELETE CASCADE, `created_at` DATETIME, `total_amount` DECIMAL(10,2).
- **order_book**: `order_id` FK → `order.id` ON DELETE CASCADE, `book_id` FK → `book.id` ON DELETE CASCADE,
  `quantity` INT NOT NULL (>= 1). Составной первичный ключ `(order_id, book_id)`.

Сущность `OrderBook` — ассоциативная сущность для `ManyToMany` с дополнительным полем `quantity`.

### Пересчёт `total_amount`

`total_amount = SUM(book.price * order_book.quantity)`. Сумма пересчитывается:

- при добавлении/удалении позиции (`Order::addItem()`, `Order::removeItem()`);
- при изменении количества (`OrderBook::setQuantity()`);
- в lifecycle-callbacks `prePersist`/`preUpdate` сущности `Order`;
- сервисом `App\Service\OrderTotalCalculator` в контроллере заказа;
- при изменении цены книги или удалении книги (затрагиваются все заказы с этой книгой).

Арифметика ведётся в целых копейках (`App\Util\Money`), чтобы избежать погрешностей `float`.

### Каскадное удаление

- Удаление покупателя удаляет его заказы (ORM `cascade: remove` + FK `ON DELETE CASCADE`) и позиции заказов.
- Удаление заказа удаляет его позиции (`orphanRemoval` + FK `ON DELETE CASCADE`).
- Удаление книги убирает её из существующих заказов и пересчитывает их суммы.

## Структура кода

- `src/Entity/` — `Customer`, `Book`, `Order`, `OrderBook` (атрибуты Doctrine ORM, валидация).
- `src/Repository/` — репозитории сущностей.
- `src/Service/ReportService.php` — все 5 отчётов на Doctrine QueryBuilder / DQL.
- `src/Service/OrderTotalCalculator.php` — пересчёт суммы заказа.
- `src/Form/` — `CustomerType`, `BookType`, `OrderType`, `OrderItemType` (коллекция позиций).
- `src/Controller/` — тонкие контроллеры: `HomeController`, `CustomerController`, `BookController`,
  `OrderController`, `ReportController`, `ApiController`.
- `src/Util/Money.php` — операции с деньгами в копейках.
- `src/DataFixtures/AppFixtures.php` — демо-данные: 5 покупателей, 7 книг, 5 заказов.
- `migrations/` — миграция схемы (`doctrine:migrations:diff`).
- `templates/` — Twig-шаблоны (страницы отчётов, CRUD, формы).
- `public/css/app.css`, `public/js/order-form.js` — оформление и добавление позиций заказа.

## Демо-данные

Фикстуры загружают покупателей (включая двух без заказов), книги (включая две книги с одинаковой
максимальной ценой 1490.00) и 5 заказов. Контрольные значения:

- Отчёт 4.1: Анна — 2 заказа, Иван — 2, Мария — 1, Дмитрий — 0, Елена — 0.
- Отчёт 4.3 (топ-3): Анна — 3220.00, Мария — 2510.00, Иван — 2260.00.
- Отчёт 4.4: средняя сумма заказа — 1598.00.
- Отчёт 4.5: «Война и мир» 1490.00 и «Тихий Дон» 1490.00.

## Примечания по окружению

- В системе установлен PHP 8.5 без расширения `pdo_sqlite`, поэтому используется MariaDB через `pdo_mysql`.
- `DATABASE_URL` в `.env` указывает на локальный экземпляр MariaDB (`127.0.0.1:3307`, `bookstore/bookstore`).
- В тестовом окружении Doctrine добавляет суффикс `_test` к имени БД (`bookstore_test`).
- Тесты очищают только `bookstore_test`; демо-данные в `bookstore` не затрагиваются.
