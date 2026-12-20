<?php

declare(strict_types=1);

namespace App\Controller;

use App\Service\ReportService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api')]
final class ApiController extends AbstractController
{
    public function __construct(
        private readonly ReportService $reportService,
    ) {
    }

    #[Route('/customers-with-order-count', name: 'app_api_customers_with_order_count', methods: ['GET'])]
    public function customersWithOrderCount(): JsonResponse
    {
        return $this->respond($this->reportService->getCustomersWithOrderCount());
    }

    #[Route('/orders-with-total', name: 'app_api_orders_with_total', methods: ['GET'])]
    public function ordersWithTotal(): JsonResponse
    {
        return $this->respond($this->reportService->getOrdersWithTotal());
    }

    #[Route('/top-3-customers', name: 'app_api_top_3_customers', methods: ['GET'])]
    public function top3Customers(): JsonResponse
    {
        return $this->respond($this->reportService->getTopCustomers(3));
    }

    #[Route('/average-order-amount', name: 'app_api_average_order_amount', methods: ['GET'])]
    public function averageOrderAmount(): JsonResponse
    {
        return $this->respond(['average' => $this->reportService->getAverageOrderAmount()]);
    }

    #[Route('/most-expensive-book', name: 'app_api_most_expensive_book', methods: ['GET'])]
    public function mostExpensiveBook(): JsonResponse
    {
        return $this->respond($this->reportService->getMostExpensiveBooks());
    }

    /**
     * @param array<mixed> $data
     */
    private function respond(array $data): JsonResponse
    {
        $response = new JsonResponse($data);
        $response->setEncodingOptions($response->getEncodingOptions() | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);

        return $response;
    }
}
