<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Order;
use App\Form\OrderType;
use App\Service\OrderTotalCalculator;
use App\Service\ReportService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/orders')]
final class OrderController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly ReportService $reportService,
        private readonly OrderTotalCalculator $totalCalculator,
    ) {
    }

    #[Route('', name: 'app_order_index', methods: ['GET'])]
    public function index(): Response
    {
        return $this->render('order/index.html.twig', [
            'orders' => $this->reportService->getOrdersWithTotal(),
        ]);
    }

    #[Route('/new', name: 'app_order_new', methods: ['GET', 'POST'])]
    public function new(Request $request): Response
    {
        $order = new Order();
        $form = $this->createForm(OrderType::class, $order);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->totalCalculator->recalculate($order);
            $this->em->persist($order);
            $this->em->flush();

            $this->addFlash('success', 'Заказ успешно создан.');

            return $this->redirectToRoute('app_order_index');
        }

        return $this->render('order/new.html.twig', [
            'form' => $form,
        ]);
    }

    #[Route('/{id}/edit', name: 'app_order_edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function edit(Request $request, Order $order): Response
    {
        $form = $this->createForm(OrderType::class, $order);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->totalCalculator->recalculate($order);
            $this->em->flush();

            $this->addFlash('success', 'Заказ обновлён.');

            return $this->redirectToRoute('app_order_index');
        }

        return $this->render('order/edit.html.twig', [
            'order' => $order,
            'form' => $form,
        ]);
    }

    #[Route('/{id}/delete', name: 'app_order_delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function delete(Request $request, Order $order): Response
    {
        if (!$this->isCsrfTokenValid('delete-order-' . $order->getId(), (string) $request->request->get('_token', ''))) {
            $this->addFlash('error', 'Неверный CSRF-токен. Удаление отменено.');

            return $this->redirectToRoute('app_order_index');
        }

        $this->em->remove($order);
        $this->em->flush();

        $this->addFlash('success', 'Заказ удалён.');

        return $this->redirectToRoute('app_order_index');
    }
}
