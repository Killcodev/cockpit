<?php

namespace App\Controller;

use App\Entity\Board;
use App\Entity\Column;
use App\Entity\Task;
use App\Repository\BoardRepository;
use App\Repository\ColumnRepository;
use App\Repository\TaskRepository;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;

class TaskController extends AbstractController
{
    #[Route(path: '/tasks', name: 'app_task_index', methods: ['GET'])]
    public function backlog(BoardRepository $boardRepository, TaskRepository $taskRepository): Response
    {
        $boards = $boardRepository->findBy([], ['id' => 'DESC']);
        $backlogTasks = $taskRepository->findBy(['board' => null, 'boardColumn' => null], ['position' => 'ASC', 'id' => 'ASC']);

        return $this->render('task/index.html.twig', [
            'boards' => $boards,
            'backlogTasks' => $backlogTasks,
        ]);
    }

    #[Route(path: '/tasks/boards', name: 'app_task_board_create', methods: ['POST'])]
    public function createBoard(Request $request, EntityManagerInterface $entityManager, UserRepository $userRepository): RedirectResponse
    {
        $name = trim((string) $request->request->get('name'));
        $description = trim((string) $request->request->get('description'));

        if ($name === '') {
            $this->addFlash('error', 'Give your board a name before creating it.');

            return $this->redirectToRoute('app_task_index');
        }

        $owner = $this->getUser();
        if (!$owner) {
            $owner = $userRepository->findOneBy([]);
        }

        if (!$owner) {
            $this->addFlash('error', 'You need at least one user before creating a board.');

            return $this->redirectToRoute('app_task_index');
        }

        $board = (new Board())
            ->setName($name)
            ->setDescription($description !== '' ? $description : null)
            ->setOwner($owner);

        $entityManager->persist($board);
        $entityManager->flush();

        $this->addFlash('success', sprintf('Board "%s" created.', $board->getName()));

        return $this->redirectToRoute('app_task_board_show', ['id' => $board->getId()]);
    }

    #[Route(path: '/tasks/boards/{id}', name: 'app_task_board_show', methods: ['GET'])]
    public function showBoard(
        Board $board,
        ColumnRepository $columnRepository,
        TaskRepository $taskRepository,
        BoardRepository $boardRepository
    ): Response {
        $columns = $columnRepository->findBy(['board' => $board], ['position' => 'ASC']);
        $tasksByColumn = [];

        foreach ($columns as $column) {
            $tasksByColumn[$column->getId()] = $taskRepository->findBy(
                ['boardColumn' => $column],
                ['position' => 'ASC', 'id' => 'ASC']
            );
        }

        return $this->render('task/board.html.twig', [
            'board' => $board,
            'columns' => $columns,
            'tasksByColumn' => $tasksByColumn,
            'boards' => $boardRepository->findBy([], ['id' => 'DESC']),
        ]);
    }

    #[Route(path: '/tasks/boards/{id}/columns', name: 'app_task_column_create', methods: ['POST'])]
    public function createColumn(Board $board, Request $request, EntityManagerInterface $entityManager): RedirectResponse
    {
        $name = trim((string) $request->request->get('name'));

        $existingPositions = array_map(
            static fn (Column $column) => $column->getPosition() ?? 0,
            $board->getColumns()->toArray()
        );
        $nextPosition = empty($existingPositions) ? 1 : max($existingPositions) + 1;

        if ($name === '') {
            $name = sprintf('Column %d', $nextPosition);
        }

        $column = (new Column())
            ->setBoard($board)
            ->setName($name)
            ->setPosition($nextPosition);

        $entityManager->persist($column);
        $entityManager->flush();

        $this->addFlash('success', 'Column created.');

        return $this->redirectToRoute('app_task_board_show', ['id' => $board->getId()]);
    }

    #[Route(path: '/tasks/boards/{id}/delete', name: 'app_task_board_delete', methods: ['POST'])]
    public function deleteBoard(Board $board, EntityManagerInterface $entityManager): RedirectResponse
    {
        foreach ($board->getTasks() as $task) {
            $entityManager->remove($task);
        }

        foreach ($board->getColumns() as $column) {
            $entityManager->remove($column);
        }

        $entityManager->remove($board);
        $entityManager->flush();

        $this->addFlash('success', 'Board deleted.');

        return $this->redirectToRoute('app_task_index');
    }

    #[Route(path: '/tasks/create', name: 'app_task_create', methods: ['POST'])]
    public function createTask(
        Request $request,
        BoardRepository $boardRepository,
        ColumnRepository $columnRepository,
        EntityManagerInterface $entityManager,
        TaskRepository $taskRepository
    ): RedirectResponse {
        $title = trim((string) $request->request->get('title'));
        $description = trim((string) $request->request->get('description'));
        $priority = (int) $request->request->get('priority', 2);
        $boardId = $request->request->get('board_id');
        $columnId = $request->request->get('column_id');

        if ($title === '') {
            $this->addFlash('error', 'Task title is required.');

            return $this->redirectAfterTaskAction($boardId ? (int) $boardId : null);
        }

        $board = null;
        $column = null;

        if ($boardId) {
            $board = $boardRepository->find($boardId);
        }

        if ($columnId) {
            $column = $columnRepository->find($columnId);
            if ($board && $column && $column->getBoard()->getId() !== $board->getId()) {
                $column = null;
            } elseif (!$board && $column) {
                $board = $column->getBoard();
            }
        }

        $now = new \DateTimeImmutable();

        $nextPosition = $this->getNextPosition($taskRepository, $board, $column);

        $task = (new Task())
            ->setTitle($title)
            ->setDescription($description !== '' ? $description : null)
            ->setPriority($priority ?: 1)
            ->setCreatedAt($now)
            ->setUpdatedAt($now)
            ->setPosition($nextPosition)
            ->setBoard($board)
            ->setBoardColumn($column);

        $entityManager->persist($task);
        $entityManager->flush();

        $this->addFlash('success', 'Task created.');

        return $this->redirectAfterTaskAction($board?->getId());
    }

    #[Route(path: '/tasks/{id}/move', name: 'app_task_move', methods: ['POST'])]
    public function moveTask(
        Task $task,
        Request $request,
        BoardRepository $boardRepository,
        ColumnRepository $columnRepository,
        EntityManagerInterface $entityManager,
        TaskRepository $taskRepository
    ): RedirectResponse {
        $destination = $request->request->get('destination');

        if ($destination === 'backlog') {
            $task->setBoard(null);
            $task->setBoardColumn(null);
            $task->setPosition($this->getNextPosition($taskRepository, null, null));
        } else {
            $boardId = $request->request->get('target_board_id');
            $columnId = $request->request->get('target_column_id');

            $board = $boardId ? $boardRepository->find($boardId) : null;
            $column = $columnId ? $columnRepository->find($columnId) : null;

            if ($column && $board && $column->getBoard()->getId() !== $board->getId()) {
                $column = null;
            }

            if ($column && !$board) {
                $board = $column->getBoard();
            }

            $task->setBoard($board);
            $task->setBoardColumn($column && $board ? $column : null);
            $task->setPosition($this->getNextPosition($taskRepository, $board, $column));
        }

        $task->setUpdatedAt(new \DateTimeImmutable());
        $entityManager->flush();

        $redirectBoardId = $request->request->get('current_board_id');
        if (!$redirectBoardId && $task->getBoard()) {
            $redirectBoardId = $task->getBoard()->getId();
        }

        $this->addFlash('success', 'Task updated.');

        $redirectPreference = $request->request->get('redirect_to');
        if ($redirectPreference === 'board' && $redirectBoardId) {
            return $this->redirectAfterTaskAction((int) $redirectBoardId);
        }

        return $this->redirectAfterTaskAction($destination === 'backlog' ? null : ($redirectBoardId ? (int) $redirectBoardId : null));
    }

    #[Route(path: '/tasks/{id}/delete', name: 'app_task_delete', methods: ['POST'])]
    public function deleteTask(Task $task, Request $request, EntityManagerInterface $entityManager): RedirectResponse
    {
        $redirectBoardId = $request->request->get('current_board_id');

        if (!$redirectBoardId && $task->getBoard()) {
            $redirectBoardId = $task->getBoard()->getId();
        }

        $entityManager->remove($task);
        $entityManager->flush();

        $this->addFlash('success', 'Task deleted.');

        return $this->redirectAfterTaskAction($redirectBoardId ? (int) $redirectBoardId : null);
    }

    #[Route(path: '/tasks/{id}/move-to-board', name: 'app_task_move_to_board', methods: ['POST'])]
    public function moveToBoard(
        Task $task,
        Request $request,
        BoardRepository $boardRepository,
        ColumnRepository $columnRepository,
        TaskRepository $taskRepository,
        EntityManagerInterface $entityManager
    ): JsonResponse {
        if ($task->getBoard() || $task->getBoardColumn()) {
            return new JsonResponse(['error' => 'Only backlog tasks can be moved to boards via drag-and-drop.'], Response::HTTP_BAD_REQUEST);
        }

        try {
            $payload = $request->toArray();
        } catch (\Throwable) {
            return new JsonResponse(['error' => 'Invalid payload.'], Response::HTTP_BAD_REQUEST);
        }

        $boardId = (int) ($payload['board_id'] ?? 0);
        if ($boardId <= 0) {
            return new JsonResponse(['error' => 'Board is required.'], Response::HTTP_BAD_REQUEST);
        }

        $board = $boardRepository->find($boardId);
        if (!$board) {
            return new JsonResponse(['error' => 'Board not found.'], Response::HTTP_NOT_FOUND);
        }

        $targetColumn = $columnRepository->findOneBy(['board' => $board], ['position' => 'ASC', 'id' => 'ASC']);
        if (!$targetColumn) {
            return new JsonResponse(['error' => 'Target board has no columns.'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $task->setBoard($board);
        $task->setBoardColumn($targetColumn);
        $task->setPosition($this->getNextPosition($taskRepository, $board, $targetColumn));
        $task->setUpdatedAt(new \DateTimeImmutable());

        $entityManager->flush();

        return new JsonResponse([
            'status' => 'ok',
            'task' => [
                'id' => $task->getId(),
                'board_id' => $board->getId(),
                'column_id' => $targetColumn->getId(),
            ],
        ]);
    }

    #[Route(path: '/tasks/columns/{id}/inline-update', name: 'app_task_column_inline_update', methods: ['POST'])]
    public function inlineUpdateColumn(Column $column, Request $request, EntityManagerInterface $entityManager): JsonResponse
    {
        try {
            $payload = $request->toArray();
        } catch (\Throwable) {
            return new JsonResponse(['error' => 'Invalid payload.'], Response::HTTP_BAD_REQUEST);
        }

        if (!array_key_exists('name', $payload)) {
            return new JsonResponse(['error' => 'Column name is required.'], Response::HTTP_BAD_REQUEST);
        }

        $name = trim((string) $payload['name']);

        if ($name === '') {
            return new JsonResponse(['error' => 'Column name cannot be empty.'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        if ($column->getName() !== $name) {
            $column->setName($name);
            $entityManager->flush();
        }

        return new JsonResponse([
            'status' => 'ok',
            'column' => [
                'id' => $column->getId(),
                'name' => $column->getName(),
            ],
        ]);
    }

    #[Route(path: '/tasks/columns/{id}/reorder', name: 'app_task_column_reorder', methods: ['POST'])]
    public function reorderColumn(Column $column, Request $request, TaskRepository $taskRepository, EntityManagerInterface $entityManager): JsonResponse
    {
        try {
            $payload = $request->toArray();
        } catch (\Throwable) {
            return new JsonResponse(['error' => 'Invalid payload'], Response::HTTP_BAD_REQUEST);
        }

        $order = $payload['order'] ?? [];

        if (!is_array($order)) {
            return new JsonResponse(['error' => 'Order must be an array'], Response::HTTP_BAD_REQUEST);
        }

        $tasks = $taskRepository->findBy(['id' => $order]);
        $taskMap = [];
        foreach ($tasks as $task) {
            $taskMap[$task->getId()] = $task;
        }

        $inOrder = array_flip($order);
        $position = 1;
        foreach ($order as $taskId) {
            if (!isset($taskMap[$taskId])) {
                continue;
            }
            $task = $taskMap[$taskId];
            $task->setBoard($column->getBoard());
            $task->setBoardColumn($column);
            $task->setPosition($position++);
            $task->setUpdatedAt(new \DateTimeImmutable());
        }

        $existingInColumn = $taskRepository->findBy(
            ['boardColumn' => $column],
            ['position' => 'ASC', 'id' => 'ASC']
        );

        foreach ($existingInColumn as $task) {
            if (isset($inOrder[$task->getId()])) {
                continue;
            }
            $task->setBoard($column->getBoard());
            $task->setBoardColumn($column);
            $task->setPosition($position++);
            $task->setUpdatedAt(new \DateTimeImmutable());
        }

        $entityManager->flush();

        return new JsonResponse(['status' => 'ok']);
    }

    #[Route(path: '/tasks/{id}/inline-update', name: 'app_task_inline_update', methods: ['POST'])]
    public function inlineUpdate(Task $task, Request $request, EntityManagerInterface $entityManager): JsonResponse
    {
        if ($task->getBoard() || $task->getBoardColumn()) {
            return new JsonResponse(['error' => 'Only backlog tasks can be edited inline.'], Response::HTTP_BAD_REQUEST);
        }

        try {
            $payload = $request->toArray();
        } catch (\Throwable) {
            return new JsonResponse(['error' => 'Invalid payload.'], Response::HTTP_BAD_REQUEST);
        }

        $updated = false;

        if (array_key_exists('title', $payload)) {
            $title = trim((string) $payload['title']);
            if ($title === '') {
                return new JsonResponse(['error' => 'Task title cannot be empty.'], Response::HTTP_UNPROCESSABLE_ENTITY);
            }
            $task->setTitle($title);
            $updated = true;
        }

        if (array_key_exists('description', $payload)) {
            $description = trim((string) $payload['description']);
            $task->setDescription($description !== '' ? $description : null);
            $updated = true;
        }

        if (!$updated) {
            return new JsonResponse(['error' => 'No changes detected.'], Response::HTTP_BAD_REQUEST);
        }

        $task->setUpdatedAt(new \DateTimeImmutable());
        $entityManager->flush();

        return new JsonResponse([
            'status' => 'ok',
            'task' => [
                'id' => $task->getId(),
                'title' => $task->getTitle(),
                'description' => $task->getDescription(),
            ],
        ]);
    }

    #[Route(path: '/tasks/reorder', name: 'app_task_reorder', methods: ['POST'])]
    public function reorderBacklog(Request $request, TaskRepository $taskRepository, EntityManagerInterface $entityManager): JsonResponse
    {
        try {
            $payload = $request->toArray();
        } catch (\Throwable) {
            return new JsonResponse(['error' => 'Invalid payload'], Response::HTTP_BAD_REQUEST);
        }

        $order = $payload['order'] ?? [];

        if (!is_array($order) || $order === []) {
            return new JsonResponse(['error' => 'Order is required'], Response::HTTP_BAD_REQUEST);
        }

        $tasks = $taskRepository->findBy(['id' => $order, 'board' => null, 'boardColumn' => null]);
        $taskMap = [];
        foreach ($tasks as $existingTask) {
            $taskMap[$existingTask->getId()] = $existingTask;
        }

        $position = 1;
        foreach ($order as $taskId) {
            if (!isset($taskMap[$taskId])) {
                continue;
            }
            $taskMap[$taskId]->setPosition($position++);
            $taskMap[$taskId]->setUpdatedAt(new \DateTimeImmutable());
        }

        $entityManager->flush();

        return new JsonResponse(['status' => 'ok']);
    }

    private function redirectAfterTaskAction(?int $boardId): RedirectResponse
    {
        if ($boardId) {
            return $this->redirectToRoute('app_task_board_show', ['id' => $boardId]);
        }

        return $this->redirectToRoute('app_task_index');
    }

    private function getNextPosition(TaskRepository $taskRepository, ?Board $board, ?Column $column): int
    {
        return $taskRepository->getMaxPosition($board, $column) + 1;
    }
}
