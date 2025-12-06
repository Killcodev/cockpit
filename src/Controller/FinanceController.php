<?php

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;

class FinanceController extends AbstractController
{
    #[Route(path: '/finance', name: 'app_finance_index', methods: ['GET'])]
    public function index(): Response
    {
        $accounts = [
            ['name' => 'Operating', 'type' => 'Checking', 'balance' => 2450.32],
            ['name' => 'Savings', 'type' => 'Savings', 'balance' => 6200.00],
            ['name' => 'Investments', 'type' => 'Brokerage', 'balance' => 12850.76],
        ];

        $upcomingPayments = [
            ['name' => 'Rent', 'dueIn' => 'in 5 days', 'amount' => 1200.00],
            ['name' => 'Utilities', 'dueIn' => 'in 9 days', 'amount' => 180.25],
            ['name' => 'Credit card', 'dueIn' => 'in 12 days', 'amount' => 420.00],
        ];

        $budgets = [
            ['category' => 'Essentials', 'limit' => 1600.00, 'used' => 1180.50],
            ['category' => 'Savings', 'limit' => 600.00, 'used' => 400.00],
            ['category' => 'Lifestyle', 'limit' => 500.00, 'used' => 285.75],
        ];

        $totals = [
            'balance' => array_sum(array_map(static fn (array $account) => $account['balance'], $accounts)),
            'plannedIncome' => 5200.00,
            'plannedExpenses' => 3200.00,
        ];

        return $this->render('finance/index.html.twig', [
            'accounts' => $accounts,
            'upcomingPayments' => $upcomingPayments,
            'budgets' => $budgets,
            'totals' => $totals,
        ]);
    }
}
