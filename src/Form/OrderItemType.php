<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\Book;
use App\Entity\OrderBook;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Форма позиции заказа: книга + количество.
 *
 * Для уже сохранённых позиций книга заблокирована, т.к. (order_id, book_id) —
 * составной первичный ключ. Чтобы заменить книгу, удалите позицию и добавьте новую.
 */
final class OrderItemType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->addEventListener(FormEvents::PRE_SET_DATA, static function (FormEvent $event): void {
            $item = $event->getData();
            $isPersisted = $item instanceof OrderBook
                && $item->getOrder() !== null
                && $item->getBook() !== null;

            $event->getForm()
                ->add('book', EntityType::class, [
                    'class' => Book::class,
                    'choice_label' => static fn (Book $book): string => sprintf('%s — %s ₽', $book->getTitle(), $book->getPrice()),
                    'label' => 'Книга',
                    'placeholder' => '-- выберите книгу --',
                    'disabled' => $isPersisted,
                    'attr' => ['class' => 'book-select'],
                ])
                ->add('quantity', IntegerType::class, [
                    'label' => 'Количество',
                    'attr' => ['min' => 1, 'class' => 'quantity-input'],
                ]);
        });
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => OrderBook::class,
        ]);
    }
}
