<?php

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;

class HomepageController extends AbstractController
{
    #[Route(path: '/', name: 'app_homepage', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $name = (string) $request->query->get('name', 'Pilot');

        return $this->render('welcome.html.twig', [
            'name' => $name,
        ]);
    }
}

