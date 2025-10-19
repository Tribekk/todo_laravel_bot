<script setup lang="ts">
import { Head, router, usePage } from '@inertiajs/vue3';
import { computed, onMounted, reactive, ref } from 'vue';
import type { AppPageProps } from '../types';

type Status = {
    id: number;
    slug: string;
    name: string;
    color: string | null;
    sort_order: number;
};

type Task = {
    id: number;
    title: string;
    description: string | null;
    status_id: number;
    status_slug: string | null;
    status_name: string | null;
    status_color: string | null;
    category_id: number | null;
    category_name: string | null;
    category_color: string | null;
    due_at: string | null;
    completed_at: string | null;
    sort_order: number;
    created_at: string;
    updated_at: string;
};

type Category = {
    id: number;
    name: string;
    color: string | null;
    sort_order: number;
};

type BoardColumn = {
    status: Status;
    tasks: Task[];
};

const page = usePage<AppPageProps>();
const user = computed(() => page.props.auth.user);

const statuses = ref<Status[]>([]);
const categories = ref<Category[]>([]);
const board = ref<BoardColumn[]>([]);
const loading = reactive({ board: false, categories: false, statuses: false });
const dragState = ref<{ taskId: number; sourceStatusId: number } | null>(null);
const toast = reactive<{ show: boolean; message: string; variant: 'success' | 'error' }>({ show: false, message: '', variant: 'success' });
const telegramLink = reactive<{ token: string | null; expires_at: string | null }>({ token: null, expires_at: null });

const taskModalOpen = ref(false);
const editingTask = ref<Task | null>(null);
const taskForm = reactive<{ title: string; description: string; status_id: number | null; category_id: string | null; due_at: string | null }>(
    {
        title: '',
        description: '',
        status_id: null,
        category_id: null,
        due_at: null,
    },
);

const newCategory = reactive<{ name: string; color: string }>(
    {
        name: '',
        color: '#4f46e5',
    },
);

const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';

const api = async <T>(url: string, options: RequestInit = {}): Promise<T> => {
    const response = await fetch(url, {
        credentials: 'include',
        headers: {
            'Content-Type': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-CSRF-TOKEN': csrfToken,
            ...(options.headers || {}),
        },
        ...options,
    });

    if (!response.ok) {
        const data = await response.json().catch(() => ({}));
        const message = data.message ?? 'Ошибка запроса';
        throw new Error(message);
    }

    return (await response.json()) as T;
};

const loadStatuses = async () => {
    loading.statuses = true;
    try {
        statuses.value = await api<Status[]>('/api/statuses');
    } finally {
        loading.statuses = false;
    }
};

const loadCategories = async () => {
    loading.categories = true;
    try {
        categories.value = await api<Category[]>('/api/categories');
    } finally {
        loading.categories = false;
    }
};

const loadBoard = async () => {
    loading.board = true;
    try {
        const data = await api<BoardColumn[]>('/api/tasks/board');
        board.value = data.map((column) => ({
            status: column.status,
            tasks: column.tasks.slice().sort((a, b) => a.sort_order - b.sort_order),
        }));
    } finally {
        loading.board = false;
    }
};

const refreshAll = async () => {
    await Promise.all([loadStatuses(), loadCategories(), loadBoard()]);
    if (!taskForm.status_id && statuses.value.length) {
        taskForm.status_id = statuses.value[0].id;
    }
};

onMounted(async () => {
    await refreshAll();
});

const metrics = computed(() => {
    const today = new Date();
    const start = new Date(today.getFullYear(), today.getMonth(), today.getDate());
    const end = new Date(today.getFullYear(), today.getMonth(), today.getDate(), 23, 59, 59);

    let overdue = 0;
    let todayCount = 0;
    let completedToday = 0;

    board.value.forEach((column) => {
        column.tasks.forEach((task) => {
            if (task.due_at) {
                const due = new Date(task.due_at);
                if (!task.completed_at && due < new Date()) {
                    overdue += 1;
                }
                if (due >= start && due <= end) {
                    todayCount += 1;
                }
            }
            if (task.completed_at) {
                const done = new Date(task.completed_at);
                if (done >= start && done <= end) {
                    completedToday += 1;
                }
            }
        });
    });

    return { overdue, today: todayCount, completed: completedToday };
});

const showToast = (message: string, variant: 'success' | 'error' = 'success') => {
    toast.show = true;
    toast.message = message;
    toast.variant = variant;
    setTimeout(() => {
        toast.show = false;
    }, 3500);
};

const formatDate = (value: string | null) => {
    if (!value) return null;
    const date = new Date(value);
    return new Intl.DateTimeFormat('ru-RU', {
        day: '2-digit',
        month: 'short',
        hour: '2-digit',
        minute: '2-digit',
    }).format(date);
};

const categoryLabel = (task: Task) => {
    if (!task.category_name) return null;
    return task.category_name;
};

const openCreateTask = () => {
    editingTask.value = null;
    taskForm.title = '';
    taskForm.description = '';
    taskForm.status_id = statuses.value[0]?.id ?? null;
    taskForm.category_id = null;
    taskForm.due_at = null;
    taskModalOpen.value = true;
};

const openEditTask = (task: Task) => {
    editingTask.value = task;
    taskForm.title = task.title;
    taskForm.description = task.description ?? '';
    taskForm.status_id = task.status_id;
    taskForm.category_id = task.category_id ? String(task.category_id) : null;
    taskForm.due_at = task.due_at ? task.due_at.substring(0, 16) : null;
    taskModalOpen.value = true;
};

const closeTaskModal = () => {
    taskModalOpen.value = false;
};

const submitTask = async () => {
    if (!taskForm.title.trim() || !taskForm.status_id) {
        showToast('Заполните название задачи.', 'error');
        return;
    }

    const payload = {
        title: taskForm.title,
        description: taskForm.description || null,
        status_id: taskForm.status_id,
        category_id: taskForm.category_id ? Number(taskForm.category_id) : null,
        due_at: taskForm.due_at ? new Date(taskForm.due_at).toISOString() : null,
    };

    try {
        if (editingTask.value) {
            await api(`/api/tasks/${editingTask.value.id}`, {
                method: 'PUT',
                body: JSON.stringify(payload),
            });
            showToast('Задача обновлена');
        } else {
            await api('/api/tasks', {
                method: 'POST',
                body: JSON.stringify(payload),
            });
            showToast('Задача создана');
        }
        taskModalOpen.value = false;
        await loadBoard();
    } catch (error: any) {
        showToast(error.message ?? 'Не удалось сохранить задачу', 'error');
    }
};

const deleteTask = async (task: Task) => {
    if (!confirm(`Удалить задачу «${task.title}»?`)) {
        return;
    }

    try {
        await api(`/api/tasks/${task.id}`, { method: 'DELETE' });
        showToast('Задача удалена');
        await loadBoard();
    } catch (error: any) {
        showToast(error.message ?? 'Не удалось удалить задачу', 'error');
    }
};

const toggleComplete = async (task: Task) => {
    try {
        await api(`/api/tasks/${task.id}/complete`, {
            method: 'POST',
            body: JSON.stringify({ completed: !task.completed_at }),
        });
        await loadBoard();
    } catch (error: any) {
        showToast(error.message ?? 'Не удалось изменить статус', 'error');
    }
};

const onDragStart = (taskId: number, statusId: number) => {
    dragState.value = { taskId, sourceStatusId: statusId };
};

const onColumnDrop = async (statusId: number) => {
    if (!dragState.value) {
        return;
    }

    const dragged = removeTaskFromBoard(dragState.value.taskId);
    if (!dragged) {
        dragState.value = null;
        return;
    }

    const targetColumn = board.value.find((column) => column.status.id === statusId);
    if (!targetColumn) {
        dragState.value = null;
        return;
    }

    targetColumn.tasks.push(dragged.task);

    try {
        if (dragState.value.sourceStatusId !== statusId) {
            await api(`/api/tasks/${dragged.task.id}/move`, {
                method: 'POST',
                body: JSON.stringify({ status_id: statusId }),
            });
        }
        await api(`/api/statuses/${statusId}/reorder`, {
            method: 'POST',
            body: JSON.stringify({ order: targetColumn.tasks.map((t) => t.id) }),
        });
        await loadBoard();
    } catch (error: any) {
        showToast(error.message ?? 'Не удалось переместить задачу', 'error');
        await loadBoard();
    }

    dragState.value = null;
};

const onTaskDrop = async (statusId: number, beforeTaskId: number) => {
    if (!dragState.value) {
        return;
    }

    const dragged = removeTaskFromBoard(dragState.value.taskId);
    if (!dragged) {
        dragState.value = null;
        return;
    }

    const targetColumn = board.value.find((column) => column.status.id === statusId);
    if (!targetColumn) {
        dragState.value = null;
        return;
    }

    const index = targetColumn.tasks.findIndex((task) => task.id === beforeTaskId);
    if (index === -1) {
        targetColumn.tasks.push(dragged.task);
    } else {
        targetColumn.tasks.splice(index, 0, dragged.task);
    }

    try {
        if (dragState.value.sourceStatusId !== statusId) {
            await api(`/api/tasks/${dragged.task.id}/move`, {
                method: 'POST',
                body: JSON.stringify({ status_id: statusId }),
            });
        }
        await api(`/api/statuses/${statusId}/reorder`, {
            method: 'POST',
            body: JSON.stringify({ order: targetColumn.tasks.map((t) => t.id) }),
        });
        await loadBoard();
    } catch (error: any) {
        showToast(error.message ?? 'Не удалось переместить задачу', 'error');
        await loadBoard();
    }

    dragState.value = null;
};

const removeTaskFromBoard = (taskId: number): { task: Task; column: BoardColumn } | null => {
    for (const column of board.value) {
        const index = column.tasks.findIndex((task) => task.id === taskId);
        if (index !== -1) {
            const [task] = column.tasks.splice(index, 1);
            return { task, column };
        }
    }
    return null;
};

const createCategory = async () => {
    if (!newCategory.name.trim()) {
        showToast('Введите название категории', 'error');
        return;
    }

    try {
        await api('/api/categories', {
            method: 'POST',
            body: JSON.stringify({ name: newCategory.name, color: newCategory.color }),
        });
        newCategory.name = '';
        await loadCategories();
        showToast('Категория добавлена');
    } catch (error: any) {
        showToast(error.message ?? 'Не удалось создать категорию', 'error');
    }
};

const deleteCategory = async (category: Category) => {
    if (!confirm(`Удалить категорию «${category.name}»?`)) {
        return;
    }

    try {
        await api(`/api/categories/${category.id}`, { method: 'DELETE' });
        await loadCategories();
        await loadBoard();
        showToast('Категория удалена');
    } catch (error: any) {
        showToast(error.message ?? 'Не удалось удалить категорию', 'error');
    }
};

const requestTelegramLink = async () => {
    try {
        const data = await api<{ token: string; expires_at: string }>('/api/telegram/link', { method: 'POST' });
        telegramLink.token = data.token;
        telegramLink.expires_at = data.expires_at;
        showToast('Код привязки создан');
    } catch (error: any) {
        showToast(error.message ?? 'Не удалось создать код', 'error');
    }
};

const logout = () => {
    router.post('/logout');
};
</script>

<template>
    <Head title="Задачи" />
    <div class="min-h-screen bg-slate-100">
        <header class="flex flex-col gap-4 border-b border-slate-200 bg-white/90 px-6 py-5 backdrop-blur-sm sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h1 class="text-xl font-semibold text-slate-900">Рабочее пространство</h1>
                <p class="text-sm text-slate-500">Управляйте задачами в вебе и Telegram без разрывов контекста.</p>
            </div>
            <div class="flex items-center gap-4">
                <div class="hidden text-right sm:block">
                    <p class="text-sm font-medium text-slate-900">{{ user?.name }}</p>
                    <p class="text-xs text-slate-500">{{ user?.email }}</p>
                </div>
                <button
                    class="rounded-full bg-slate-900 px-4 py-2 text-sm font-semibold text-white shadow-sm transition hover:bg-slate-700"
                    @click="openCreateTask"
                >
                    + Новая задача
                </button>
                <button
                    class="rounded-full border border-slate-200 px-4 py-2 text-sm font-semibold text-slate-600 transition hover:border-slate-300 hover:text-slate-900"
                    @click="logout"
                >
                    Выйти
                </button>
            </div>
        </header>

        <main class="mx-auto grid max-w-[1600px] gap-6 px-4 py-6 lg:grid-cols-[minmax(0,1fr)_320px] lg:px-8">
            <section class="overflow-hidden rounded-3xl bg-white shadow-sm">
                <div class="flex items-center justify-between border-b border-slate-200 px-6 py-4">
                    <div>
                        <h2 class="text-lg font-semibold text-slate-900">Канбан-доска</h2>
                        <p class="text-xs text-slate-500">Перетаскивайте карточки между статусами или откройте задачу для редактирования.</p>
                    </div>
                    <div class="flex gap-4 text-sm text-slate-500">
                        <div class="rounded-full bg-blue-50 px-3 py-1 text-blue-600">Сегодня: {{ metrics.today }}</div>
                        <div class="rounded-full bg-emerald-50 px-3 py-1 text-emerald-600">Сделано: {{ metrics.completed }}</div>
                        <div class="rounded-full bg-rose-50 px-3 py-1 text-rose-600">Просрочено: {{ metrics.overdue }}</div>
                    </div>
                </div>

                <div class="relative">
                    <div v-if="loading.board" class="absolute inset-0 z-10 flex items-center justify-center bg-white/60">
                        <div class="h-10 w-10 animate-spin rounded-full border-4 border-slate-200 border-t-blue-500" />
                    </div>
                    <div class="overflow-x-auto px-4 pb-6 pt-4">
                        <div class="flex min-w-max gap-5">
                            <div v-for="column in board" :key="column.status.id" class="flex w-80 flex-shrink-0 flex-col">
                                <div
                                    class="rounded-2xl border border-slate-100 bg-slate-50/80 p-4 shadow-inner"
                                    @dragover.prevent
                                    @drop.prevent="onColumnDrop(column.status.id)"
                                >
                                    <div class="flex items-center justify-between">
                                        <div class="flex items-center gap-2">
                                            <span
                                                class="inline-flex h-2.5 w-2.5 rounded-full"
                                                :style="{ backgroundColor: column.status.color ?? '#cbd5f5' }"
                                            />
                                            <h3 class="text-sm font-semibold text-slate-700">{{ column.status.name }}</h3>
                                        </div>
                                        <span class="text-xs text-slate-400">{{ column.tasks.length }}</span>
                                    </div>
                                    <div class="mt-4 space-y-3">
                                        <p v-if="!column.tasks.length" class="rounded-xl border border-dashed border-slate-200 p-3 text-center text-xs text-slate-400">
                                            Перетащите карточку сюда
                                        </p>
                                        <article
                                            v-for="task in column.tasks"
                                            :key="task.id"
                                            draggable="true"
                                            class="group rounded-2xl border border-slate-200 bg-white p-4 shadow-sm transition hover:-translate-y-0.5 hover:shadow-md"
                                            @dragstart="onDragStart(task.id, column.status.id)"
                                            @dragover.prevent
                                            @drop.prevent="onTaskDrop(column.status.id, task.id)"
                                        >
                                            <div class="flex items-start justify-between gap-3">
                                                <div>
                                                    <h4 class="text-sm font-semibold text-slate-900">{{ task.title }}</h4>
                                                    <p v-if="task.description" class="mt-1 line-clamp-3 text-xs text-slate-500">{{ task.description }}</p>
                                                </div>
                                                <div class="flex gap-2">
                                                    <button
                                                        class="rounded-full border border-slate-200 px-2 py-1 text-xs text-slate-500 transition hover:border-blue-200 hover:text-blue-600"
                                                        @click="openEditTask(task)"
                                                    >
                                                        ✏️
                                                    </button>
                                                    <button
                                                        class="rounded-full border border-slate-200 px-2 py-1 text-xs text-slate-500 transition hover:border-rose-200 hover:text-rose-600"
                                                        @click="deleteTask(task)"
                                                    >
                                                        🗑
                                                    </button>
                                                </div>
                                            </div>
                                            <div class="mt-3 flex flex-wrap items-center gap-2 text-[11px] text-slate-500">
                                                <span v-if="categoryLabel(task)" class="inline-flex items-center gap-1 rounded-full bg-slate-100 px-2 py-1">
                                                    <span
                                                        class="h-2 w-2 rounded-full"
                                                        :style="{ backgroundColor: task.category_color ?? '#94a3b8' }"
                                                    />
                                                    {{ categoryLabel(task) }}
                                                </span>
                                                <span
                                                    v-if="task.due_at"
                                                    :class="[
                                                        'inline-flex items-center gap-1 rounded-full px-2 py-1',
                                                        task.completed_at
                                                            ? 'bg-emerald-50 text-emerald-600'
                                                            : new Date(task.due_at) < new Date()
                                                                ? 'bg-rose-50 text-rose-600'
                                                                : 'bg-blue-50 text-blue-600',
                                                    ]"
                                                >
                                                    🗓 {{ formatDate(task.due_at) }}
                                                </span>
                                                <button
                                                    class="ml-auto inline-flex items-center gap-1 rounded-full border border-slate-200 px-2 py-1 text-[11px] text-slate-500 transition hover:border-emerald-300 hover:text-emerald-600"
                                                    @click="toggleComplete(task)"
                                                >
                                                    <span v-if="task.completed_at">↩️ Вернуть</span>
                                                    <span v-else>✅ Выполнить</span>
                                                </button>
                                            </div>
                                        </article>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            <aside class="space-y-5">
                <div class="rounded-3xl bg-white p-6 shadow-sm">
                    <h3 class="text-sm font-semibold text-slate-900">Категории</h3>
                    <p class="mt-1 text-xs text-slate-500">Группируйте задачи по проектам или областям.</p>
                    <form class="mt-4 space-y-3" @submit.prevent="createCategory">
                        <div>
                            <label class="text-xs text-slate-500">Название</label>
                            <input
                                v-model="newCategory.name"
                                type="text"
                                class="mt-1 w-full rounded-xl border border-slate-200 px-3 py-2 text-sm text-slate-900 focus:border-blue-500 focus:ring-2 focus:ring-blue-100"
                                placeholder="Например, Маркетинг"
                            />
                        </div>
                        <div>
                            <label class="text-xs text-slate-500">Цвет</label>
                            <div class="mt-1 flex items-center gap-3">
                                <input v-model="newCategory.color" type="color" class="h-10 w-14 rounded" />
                                <input
                                    v-model="newCategory.color"
                                    type="text"
                                    class="w-full rounded-xl border border-slate-200 px-3 py-2 text-sm text-slate-900 focus:border-blue-500 focus:ring-2 focus:ring-blue-100"
                                />
                            </div>
                        </div>
                        <button class="w-full rounded-xl bg-slate-900 px-4 py-2 text-sm font-semibold text-white shadow-sm transition hover:bg-slate-700">
                            Добавить категорию
                        </button>
                    </form>
                    <ul class="mt-5 space-y-2">
                        <li v-for="category in categories" :key="category.id" class="flex items-center justify-between rounded-xl border border-slate-100 px-3 py-2 text-sm">
                            <div class="flex items-center gap-2">
                                <span class="inline-flex h-2.5 w-2.5 rounded-full" :style="{ backgroundColor: category.color ?? '#cbd5f5' }" />
                                <span>{{ category.name }}</span>
                            </div>
                            <button class="text-xs text-rose-500 hover:text-rose-600" @click="deleteCategory(category)">Удалить</button>
                        </li>
                    </ul>
                </div>

                <div class="rounded-3xl bg-white p-6 shadow-sm">
                    <h3 class="text-sm font-semibold text-slate-900">Telegram</h3>
                    <p class="mt-1 text-xs text-slate-500">
                        Получите код и отправьте команду <span class="font-mono text-slate-700">/link КОД</span> боту. После привязки используйте команды /today, /overdue и быстрые кнопки.
                    </p>
                    <button
                        class="mt-4 w-full rounded-xl bg-blue-600 px-4 py-2 text-sm font-semibold text-white shadow-sm transition hover:bg-blue-700"
                        @click="requestTelegramLink"
                    >
                        Получить код привязки
                    </button>
                    <div v-if="telegramLink.token" class="mt-4 rounded-2xl border border-blue-100 bg-blue-50 p-4 text-center text-sm text-blue-700">
                        <p class="text-xs uppercase tracking-wide text-blue-500">Код для Telegram</p>
                        <p class="mt-1 text-2xl font-semibold">{{ telegramLink.token }}</p>
                        <p class="mt-1 text-xs text-blue-500">Действителен до {{ formatDate(telegramLink.expires_at) }}</p>
                    </div>
                </div>

                <div class="rounded-3xl bg-white p-6 shadow-sm">
                    <h3 class="text-sm font-semibold text-slate-900">Советы</h3>
                    <ul class="mt-3 space-y-3 text-sm text-slate-600">
                        <li class="rounded-2xl bg-slate-50 p-3">
                            Быстро создавайте задачи: напишите боту «Создать задачу "Позвонить маме" на завтра».
                        </li>
                        <li class="rounded-2xl bg-slate-50 p-3">
                            Отмечайте задачи выполненными с помощью inline-кнопок прямо в Telegram.
                        </li>
                        <li class="rounded-2xl bg-slate-50 p-3">
                            В вебе перетягивайте задачи по статусам и управляйте проектами в одном месте.
                        </li>
                    </ul>
                </div>
            </aside>
        </main>

        <transition name="fade">
            <div v-if="taskModalOpen" class="fixed inset-0 z-30 flex items-center justify-center bg-slate-900/60 px-4 py-10">
                <div class="w-full max-w-xl rounded-3xl bg-white p-6 shadow-xl">
                    <div class="flex items-center justify-between">
                        <h3 class="text-lg font-semibold text-slate-900">{{ editingTask ? 'Редактирование задачи' : 'Новая задача' }}</h3>
                        <button class="text-slate-400 hover:text-slate-600" @click="closeTaskModal">✖️</button>
                    </div>
                    <form class="mt-4 space-y-4" @submit.prevent="submitTask">
                        <div>
                            <label class="text-xs text-slate-500">Название</label>
                            <input
                                v-model="taskForm.title"
                                type="text"
                                required
                                class="mt-1 w-full rounded-xl border border-slate-200 px-3 py-2 text-sm text-slate-900 focus:border-blue-500 focus:ring-2 focus:ring-blue-100"
                                placeholder="Например, Подготовить отчёт"
                            />
                        </div>
                        <div>
                            <label class="text-xs text-slate-500">Описание</label>
                            <textarea
                                v-model="taskForm.description"
                                rows="3"
                                class="mt-1 w-full rounded-xl border border-slate-200 px-3 py-2 text-sm text-slate-900 focus:border-blue-500 focus:ring-2 focus:ring-blue-100"
                                placeholder="Дополнительные детали"
                            />
                        </div>
                        <div class="grid gap-4 sm:grid-cols-2">
                            <div>
                                <label class="text-xs text-slate-500">Статус</label>
                                <select
                                    v-model="taskForm.status_id"
                                    class="mt-1 w-full rounded-xl border border-slate-200 px-3 py-2 text-sm text-slate-900 focus:border-blue-500 focus:ring-2 focus:ring-blue-100"
                                >
                                    <option v-for="status in statuses" :key="status.id" :value="status.id">{{ status.name }}</option>
                                </select>
                            </div>
                            <div>
                                <label class="text-xs text-slate-500">Категория</label>
                                <select
                                    v-model="taskForm.category_id"
                                    class="mt-1 w-full rounded-xl border border-slate-200 px-3 py-2 text-sm text-slate-900 focus:border-blue-500 focus:ring-2 focus:ring-blue-100"
                                >
                                    <option :value="null">Без категории</option>
                                    <option v-for="category in categories" :key="category.id" :value="String(category.id)">{{ category.name }}</option>
                                </select>
                            </div>
                            <div class="sm:col-span-2">
                                <label class="text-xs text-slate-500">Дедлайн</label>
                                <input
                                    v-model="taskForm.due_at"
                                    type="datetime-local"
                                    class="mt-1 w-full rounded-xl border border-slate-200 px-3 py-2 text-sm text-slate-900 focus:border-blue-500 focus:ring-2 focus:ring-blue-100"
                                />
                            </div>
                        </div>
                        <div class="flex justify-end gap-3">
                            <button type="button" class="rounded-xl border border-slate-200 px-4 py-2 text-sm text-slate-500" @click="closeTaskModal">
                                Отмена
                            </button>
                            <button type="submit" class="rounded-xl bg-blue-600 px-5 py-2 text-sm font-semibold text-white shadow-sm hover:bg-blue-700">
                                {{ editingTask ? 'Сохранить' : 'Создать' }}
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </transition>

        <transition name="fade">
            <div
                v-if="toast.show"
                class="fixed right-6 top-6 z-40 flex items-center gap-3 rounded-2xl px-4 py-3 text-sm shadow-lg"
                :class="toast.variant === 'success' ? 'bg-emerald-50 text-emerald-700' : 'bg-rose-50 text-rose-700'"
            >
                <span v-if="toast.variant === 'success'">✅</span>
                <span v-else>⚠️</span>
                <span>{{ toast.message }}</span>
            </div>
        </transition>
    </div>
</template>

<style scoped>
.fade-enter-active,
.fade-leave-active {
    transition: opacity 0.2s ease;
}

.fade-enter-from,
.fade-leave-to {
    opacity: 0;
}
</style>
