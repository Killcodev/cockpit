<?php

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;

class TaskController extends AbstractController
{
    #[Route(path: '/tasks', name: 'app_task_index', methods: ['GET'])]
    public function index(): Response
    {
        return $this->render('task/index.html.twig');
    }
}
