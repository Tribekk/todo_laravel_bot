<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';

const form = useForm({
    email: '',
    password: '',
    remember: false,
});

const submit = () => {
    form.post('/login', {
        onFinish: () => form.reset('password'),
    });
};
</script>

<template>
    <Head title="Вход" />
    <div class="flex min-h-screen flex-col items-center justify-center bg-slate-100 px-4 py-12">
        <div class="w-full max-w-md rounded-2xl bg-white p-8 shadow-xl">
            <div class="mb-8 text-center">
                <h1 class="text-2xl font-semibold text-slate-900">TodoHub</h1>
                <p class="mt-2 text-sm text-slate-500">Войдите, чтобы управлять задачами во всех интерфейсах.</p>
            </div>
            <form class="space-y-6" @submit.prevent="submit">
                <div>
                    <label class="block text-sm font-medium text-slate-600" for="email">Email</label>
                    <input
                        id="email"
                        v-model="form.email"
                        type="email"
                        required
                        autocomplete="email"
                        class="mt-1 w-full rounded-lg border border-slate-200 px-3 py-2 text-sm text-slate-900 shadow-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100"
                    />
                    <div v-if="form.errors.email" class="mt-1 text-sm text-rose-500">{{ form.errors.email }}</div>
                </div>
                <div>
                    <div class="flex items-center justify-between">
                        <label class="block text-sm font-medium text-slate-600" for="password">Пароль</label>
                        <span class="text-xs text-slate-400">demo: password</span>
                    </div>
                    <input
                        id="password"
                        v-model="form.password"
                        type="password"
                        required
                        autocomplete="current-password"
                        class="mt-1 w-full rounded-lg border border-slate-200 px-3 py-2 text-sm text-slate-900 shadow-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100"
                    />
                    <div v-if="form.errors.password" class="mt-1 text-sm text-rose-500">{{ form.errors.password }}</div>
                </div>
                <label class="inline-flex items-center gap-2 text-sm text-slate-600">
                    <input v-model="form.remember" type="checkbox" class="h-4 w-4 rounded border-slate-300 text-blue-600 focus:ring-blue-500" />
                    Запомнить меня
                </label>
                <button
                    type="submit"
                    :disabled="form.processing"
                    class="w-full rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white shadow-sm transition hover:bg-blue-700 focus:ring-2 focus:ring-blue-200 disabled:cursor-not-allowed disabled:bg-blue-300"
                >
                    Войти
                </button>
            </form>
            <p class="mt-8 text-center text-xs text-slate-400">
                Нет аккаунта? Используйте demo: <span class="font-medium text-slate-500">admin@example.com / password</span>
            </p>
            <p class="mt-2 text-center text-xs text-slate-400">
                Инструкция по привязке Telegram доступна в профиле после входа.
            </p>
        </div>
        <Link href="/" class="mt-6 text-xs text-slate-400 hover:text-slate-500">← На главную</Link>
    </div>
</template>
