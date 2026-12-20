<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Book;
use App\Form\BookType;
use App\Repository\BookRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/books')]
final class BookController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly BookRepository $bookRepository,
    ) {
    }

    #[Route('', name: 'app_book_index', methods: ['GET'])]
    public function index(): Response
    {
        return $this->render('book/index.html.twig', [
            'books' => $this->bookRepository->findBy([], ['title' => 'ASC']),
        ]);
    }

    #[Route('/new', name: 'app_book_new', methods: ['GET', 'POST'])]
    public function new(Request $request): Response
    {
        $book = new Book();
        $form = $this->createForm(BookType::class, $book);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->em->persist($book);
            $this->em->flush();

            $this->addFlash('success', 'Книга успешно добавлена.');

            return $this->redirectToRoute('app_book_index');
        }

        return $this->render('book/new.html.twig', [
            'form' => $form,
        ]);
    }

    #[Route('/{id}/edit', name: 'app_book_edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function edit(Request $request, Book $book): Response
    {
        $form = $this->createForm(BookType::class, $book);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            // Изменение цены книги влияет на итоговые суммы заказов, где она есть.
            foreach ($book->getOrderBooks() as $orderBook) {
                $orderBook->getOrder()?->recalculateTotal();
            }

            $this->em->flush();

            $this->addFlash('success', 'Данные книги обновлены.');

            return $this->redirectToRoute('app_book_index');
        }

        return $this->render('book/edit.html.twig', [
            'book' => $book,
            'form' => $form,
        ]);
    }

    #[Route('/{id}/delete', name: 'app_book_delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function delete(Request $request, Book $book): Response
    {
        if (!$this->isCsrfTokenValid('delete-book-' . $book->getId(), (string) $request->request->get('_token', ''))) {
            $this->addFlash('error', 'Неверный CSRF-токен. Удаление отменено.');

            return $this->redirectToRoute('app_book_index');
        }

        // Убираем книгу из заказов и пересчитываем их суммы.
        foreach ($book->getOrderBooks() as $orderBook) {
            $orderBook->getOrder()?->removeItem($orderBook);
        }

        $this->em->remove($book);
        $this->em->flush();

        $this->addFlash('success', 'Книга удалена.');

        return $this->redirectToRoute('app_book_index');
    }
}
