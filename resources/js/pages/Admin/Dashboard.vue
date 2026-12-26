<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { index as commission } from '@/routes/admin/commission';
import { index as payouts } from '@/routes/admin/payouts';

defineProps<{
    pendingRefunds: number;
    reviewRefunds: number;
    totalPlatformFees: number;
    totalEvents: number;
    totalUsers: number;
    stuckPayments: number;
    payoutsInReview: number;
}>();
</script>

<template>
    <Head title="Admin Dashboard" />
    <main class="mx-auto w-full max-w-4xl space-y-8 px-4 py-8">
        <h1 class="text-2xl font-bold text-foreground">Admin Dashboard</h1>

        <p v-if="payoutsInReview" role="status" class="rounded-xl border border-line bg-surface p-4 text-sm text-foreground">
            {{ payoutsInReview }} {{ payoutsInReview === 1 ? 'payout needs' : 'payouts need' }} checking.
            <Link :href="payouts().url" class="font-semibold text-brand-strong hover:underline">Review payouts</Link>
        </p>

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
            <div class="rounded-xl border border-line bg-card p-4 shadow-sm">
                <p class="text-sm text-muted-foreground">Pending Refunds</p>
                <p class="text-2xl font-semibold text-brand-strong">{{ pendingRefunds }}</p>
            </div>
            <div class="rounded-xl border border-line bg-card p-4 shadow-sm">
                <p class="text-sm text-muted-foreground">In Review</p>
                <p class="text-2xl font-semibold text-yellow-600">{{ reviewRefunds }}</p>
            </div>
            <div class="rounded-xl border border-line bg-card p-4 shadow-sm">
                <p class="text-sm text-muted-foreground">Platform Fees</p>
                <p class="text-2xl font-semibold">KES {{ totalPlatformFees.toLocaleString('en-US', { minimumFractionDigits: 2 }) }}</p>
                <Link :href="commission().url" class="text-sm font-semibold text-brand-strong hover:underline">See commission</Link>
            </div>
        </div>

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
            <div class="rounded-xl border border-line bg-card p-4 shadow-sm">
                <p class="text-sm text-muted-foreground">Total Events</p>
                <p class="text-2xl font-semibold">{{ totalEvents }}</p>
            </div>
            <div class="rounded-xl border border-line bg-card p-4 shadow-sm">
                <p class="text-sm text-muted-foreground">Total Users</p>
                <p class="text-2xl font-semibold">{{ totalUsers }}</p>
            </div>
            <div class="rounded-xl border border-line bg-card p-4 shadow-sm">
                <p class="text-sm text-muted-foreground">Stuck Payments</p>
                <p class="text-2xl font-semibold text-destructive">{{ stuckPayments }}</p>
            </div>
        </div>

        <div class="rounded-lg border border-line bg-muted p-4 text-sm text-muted-foreground">
            Use the navigation to manage refunds, organizer requests, and events.
        </div>
    </main>
</template>
