<?php

declare(strict_types=1);

namespace App\Controller;

use App\Service\ReportService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/reports')]
final class ReportController extends AbstractController
{
    public function __construct(
        private readonly ReportService $reportService,
    ) {
    }

    #[Route('/top-customers', name: 'app_report_top_customers', methods: ['GET'])]
    public function topCustomers(): Response
    {
        return $this->render('report/top_customers.html.twig', [
            'customers' => $this->reportService->getTopCustomers(),
        ]);
    }

    #[Route('/average-order', name: 'app_report_average_order', methods: ['GET'])]
    public function averageOrder(): Response
    {
        return $this->render('report/average_order.html.twig', [
            'average' => $this->reportService->getAverageOrderAmount(),
        ]);
    }

    #[Route('/most-expensive-book', name: 'app_report_most_expensive_book', methods: ['GET'])]
    public function mostExpensiveBook(): Response
    {
        return $this->render('report/most_expensive_book.html.twig', [
            'books' => $this->reportService->getMostExpensiveBooks(),
        ]);
    }
}
