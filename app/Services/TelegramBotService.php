<?php

namespace App\Services;

use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class TelegramBotService
{
    public function __construct(
        private readonly TelegramAccountService $accounts,
        private readonly TelegramLinkService $links,
        private readonly TaskService $tasks,
        private readonly StatusService $statuses,
    ) {
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function processUpdate(array $update): array
    {
        try {
            if (isset($update['message'])) {
                return $this->handleMessage($update['message']);
            }

            if (isset($update['callback_query'])) {
                return $this->handleCallback($update['callback_query']);
            }
        } catch (ValidationException $exception) {
            $chatId = Arr::get($update, 'message.chat.id') ?? Arr::get($update, 'callback_query.message.chat.id');
            if ($chatId) {
                return [[
                    'method' => 'sendMessage',
                    'chat_id' => $chatId,
                    'text' => $exception->getMessage(),
                ]];
            }
        } catch (\Throwable $exception) {
            Log::error('Telegram update error', ['exception' => $exception, 'update' => $update]);
        }

        return [];
    }

    private function handleMessage(array $message): array
    {
        $chatId = Arr::get($message, 'chat.id');
        $from = Arr::get($message, 'from');
        $text = trim((string) Arr::get($message, 'text', ''));

        if (!$chatId || !$from) {
            return [];
        }

        if ($text === '') {
            return [[
                'method' => 'sendMessage',
                'chat_id' => $chatId,
                'text' => 'Отправьте текстовое сообщение или команду.',
            ]];
        }

        if (str_starts_with($text, '/start')) {
            return [[
                'method' => 'sendMessage',
                'chat_id' => $chatId,
                'text' => $this->startMessage(),
                'parse_mode' => 'HTML',
            ]];
        }

        if (str_starts_with($text, '/link')) {
            return $this->handleLinkCommand($chatId, $from, $text);
        }

        $userId = $this->accounts->findUserIdByTelegram((int) Arr::get($from, 'id'));
        if ($userId === null) {
            return [[
                'method' => 'sendMessage',
                'chat_id' => $chatId,
                'text' => 'Аккаунт не привязан. Получите код в веб-панели и отправьте команду /link ВАШ_КОД.',
            ]];
        }

        if ($text === '/today') {
            $start = Carbon::now()->startOfDay()->toDateTimeString();
            $end = Carbon::now()->endOfDay()->toDateTimeString();

            return $this->sendTaskList($chatId, $userId, [
                'due_after' => $start,
                'due_before' => $end,
            ], 'Задачи на сегодня');
        }

        if ($text === '/overdue') {
            return $this->sendTaskList($chatId, $userId, ['overdue' => true], 'Просроченные задачи');
        }

        if ($text === '/inbox') {
            return $this->sendTaskList($chatId, $userId, ['status_ids' => [$this->statuses->defaultId()]], 'Входящие задачи');
        }

        try {
            $task = $this->tasks->createFromPhrase($userId, $text);

            return array_merge(
                [[
                    'method' => 'sendMessage',
                    'chat_id' => $chatId,
                    'text' => 'Задача создана ✅',
                ]],
                $this->taskCard($chatId, $task)
            );
        } catch (ValidationException $exception) {
            // нераспознанная фраза — покажем подсказку
        }

        return [[
            'method' => 'sendMessage',
            'chat_id' => $chatId,
            'text' => "Неизвестная команда. Используйте /today, /overdue, /inbox или 'Создать задачу \"...\" на завтра'.",
        ]];
    }

    private function handleLinkCommand(int $chatId, array $from, string $text): array
    {
        $parts = explode(' ', $text, 2);
        if (count($parts) < 2 || trim($parts[1]) === '') {
            return [[
                'method' => 'sendMessage',
                'chat_id' => $chatId,
                'text' => 'Введите команду в формате /link КОД.',
            ]];
        }

        $token = strtoupper(trim($parts[1]));

        try {
            $link = $this->links->consume($token);
            $this->accounts->upsert((int) $link['user_id'], $from);

            return [[
                'method' => 'sendMessage',
                'chat_id' => $chatId,
                'text' => 'Готово! Аккаунт успешно привязан. Используйте /today для просмотра задач.',
            ]];
        } catch (ValidationException $exception) {
            return [[
                'method' => 'sendMessage',
                'chat_id' => $chatId,
                'text' => $exception->errors()['token'][0] ?? $exception->getMessage(),
            ]];
        }
    }

    private function handleCallback(array $callback): array
    {
        $data = Arr::get($callback, 'data', '');
        $telegramId = (int) Arr::get($callback, 'from.id');
        $chatId = (int) Arr::get($callback, 'message.chat.id');
        $messageId = (int) Arr::get($callback, 'message.message_id');

        $userId = $this->accounts->findUserIdByTelegram($telegramId);
        if ($userId === null) {
            return [[
                'method' => 'answerCallbackQuery',
                'callback_query_id' => $callback['id'],
                'text' => 'Аккаунт не привязан.',
                'show_alert' => true,
            ]];
        }

        $parts = explode(':', $data);
        if (count($parts) < 2) {
            return [];
        }

        $action = $parts[1] ?? null;
        $taskId = isset($parts[2]) ? (int) $parts[2] : 0;

        if ($parts[0] !== 'task' || $taskId <= 0) {
            return [];
        }

        $responses = [[
            'method' => 'answerCallbackQuery',
            'callback_query_id' => $callback['id'],
            'text' => 'Готово',
        ]];

        switch ($action) {
            case 'done':
                $task = $this->tasks->setCompleted($userId, $taskId, true);
                $responses[] = $this->editTaskMessage($chatId, $messageId, $task);
                break;
            case 'undo':
                $task = $this->tasks->setCompleted($userId, $taskId, false);
                $responses[] = $this->editTaskMessage($chatId, $messageId, $task);
                break;
            case 'delete':
                $this->tasks->delete($userId, $taskId);
                $responses[] = [
                    'method' => 'editMessageText',
                    'chat_id' => $chatId,
                    'message_id' => $messageId,
                    'text' => 'Задача удалена.',
                ];
                break;
            case 'move':
                $statusSlug = $parts[3] ?? null;
                if ($statusSlug) {
                    $statusId = $this->statuses->idBySlug($statusSlug);
                    if ($statusId !== null) {
                        $task = $this->tasks->move($userId, $taskId, $statusId, null);
                        $responses[] = $this->editTaskMessage($chatId, $messageId, $task);
                        break;
                    }
                }
                break;
        }

        return $responses;
    }

    private function sendTaskList(int $chatId, int $userId, array $filters, string $title): array
    {
        $tasks = $this->tasks->listWithFilters($userId, $filters);

        if (empty($tasks)) {
            return [[
                'method' => 'sendMessage',
                'chat_id' => $chatId,
                'text' => $title.': пусто ✅',
            ]];
        }

        $responses = [[
            'method' => 'sendMessage',
            'chat_id' => $chatId,
            'text' => $title.': '.count($tasks).' шт.',
        ]];

        foreach (array_slice($tasks, 0, 10) as $task) {
            $responses = array_merge($responses, $this->taskCard($chatId, $task));
        }

        if (count($tasks) > 10) {
            $responses[] = [
                'method' => 'sendMessage',
                'chat_id' => $chatId,
                'text' => 'Показаны первые 10 задач. Используйте веб-панель для полного списка.',
            ];
        }

        return $responses;
    }

    private function taskCard(int $chatId, array $task): array
    {
        return [[
            'method' => 'sendMessage',
            'chat_id' => $chatId,
            'text' => $this->formatTask($task),
            'parse_mode' => 'HTML',
            'reply_markup' => [
                'inline_keyboard' => $this->taskKeyboard($task),
            ],
        ]];
    }

    private function editTaskMessage(int $chatId, int $messageId, array $task): array
    {
        return [
            'method' => 'editMessageText',
            'chat_id' => $chatId,
            'message_id' => $messageId,
            'text' => $this->formatTask($task),
            'parse_mode' => 'HTML',
            'reply_markup' => [
                'inline_keyboard' => $this->taskKeyboard($task),
            ],
        ];
    }

    private function formatTask(array $task): string
    {
        $title = $this->escape($task['title']);
        $status = $this->escape($task['status_name'] ?? 'Без статуса');
        $category = $task['category_name'] ? 'Категория: '.$this->escape($task['category_name'])."\n" : '';
        $description = $task['description'] ? "\n".$this->escape($task['description'])."\n" : '';
        $dueText = '';

        if (!empty($task['due_at'])) {
            $due = Carbon::parse($task['due_at']);
            $dueText = 'Дедлайн: '.$due->translatedFormat('d.m H:i');
            if ($task['completed_at'] === null && $due->isPast()) {
                $dueText .= ' (просрочено)';
            }
            $dueText .= "\n";
        }

        $statusLine = 'Статус: '.$status."\n";

        return "<b>{$title}</b>\n{$statusLine}{$category}{$dueText}{$description}";
    }

    /**
     * @return array<int, array<int, array<string, string>>>
     */
    private function taskKeyboard(array $task): array
    {
        $keyboard = [];
        $id = $task['id'];
        $statusSlug = $task['status_slug'] ?? '';

        if ($statusSlug === 'done') {
            $keyboard[] = [
                ['text' => '↩️ Вернуть в работу', 'callback_data' => "task:undo:{$id}"],
            ];
        } else {
            $keyboard[] = [
                ['text' => '✅ Выполнено', 'callback_data' => "task:done:{$id}"],
            ];

            if ($statusSlug !== 'in_progress') {
                $keyboard[] = [
                    ['text' => '🚀 В процесс', 'callback_data' => "task:move:{$id}:in_progress"],
                ];
            } elseif ($statusSlug !== 'todo') {
                $keyboard[] = [
                    ['text' => '📥 В ожидании', 'callback_data' => "task:move:{$id}:todo"],
                ];
            }
        }

        $keyboard[] = [
            ['text' => '🗑 Удалить', 'callback_data' => "task:delete:{$id}"],
        ];

        return $keyboard;
    }

    private function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private function startMessage(): string
    {
        return '<b>Привет!</b>\n' .
            '1. Авторизуйтесь в веб-панели и получите код привязки.\n' .
            '2. Отправьте команду <code>/link КОД</code> чтобы связать аккаунт.\n' .
            '3. Используйте /today, /overdue, /inbox или просто напишите «Создать задачу "Позвонить маме" на завтра».\n';
    }
}
