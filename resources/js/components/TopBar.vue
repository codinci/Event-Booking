<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import { ChevronsUpDown, Menu, X } from '@lucide/vue';
import { computed, onBeforeUnmount, ref } from 'vue';

import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';

import AppLogoIcon from '@/components/AppLogoIcon.vue';
import DemoBar from '@/components/DemoBar.vue';
import UserInfo from '@/components/UserInfo.vue';
import UserMenuContent from '@/components/UserMenuContent.vue';

import { dashboard, login, register } from '@/routes';
import { dashboard as adminDashboard } from '@/routes/admin';
import { index as bookingsIndex } from '@/routes/bookings';
import { index as eventsIndex } from '@/routes/events';

const page = usePage();

const user = computed(() => page.props.auth?.user);
const links = computed(() => {
    const items = [{ label: 'Explore events', href: eventsIndex().url }];

    if (user.value) {
        items.push({ label: 'My bookings', href: bookingsIndex().url });
    }

    if (user.value?.role === 'organizer') {
        items.push({ label: 'Dashboard', href: dashboard().url });
    } else if (user.value?.role === 'admin') {
        items.push({ label: 'Admin', href: adminDashboard().url });
    }

    return items;
});
const isCurrent = (href: string) => page.url.split('?')[0] === href;

const open = ref(false);
const menuButton = ref<HTMLButtonElement>();
const close = () => {
    open.value = false;
    menuButton.value?.focus();
};
onBeforeUnmount(router.on('navigate', () => (open.value = false)));
</script>

<template>
    <a href="#content" class="sr-only z-50 rounded-lg bg-card px-4 py-2 font-semibold text-foreground focus:not-sr-only focus:fixed focus:top-3 focus:left-3">
        Skip to content
    </a>
    <DemoBar />
    <header class="border-b border-line bg-surface" @keydown.esc="open && close()">
        <div
            class="mx-auto flex max-w-7xl items-center justify-between gap-4 px-4 py-3 sm:px-6 lg:px-8"
        >
            <!-- Brand -->
            <Link href="/" class="flex items-center gap-3 text-foreground">
                <div
                    class="flex h-10 w-10 items-center justify-center rounded-xl bg-brand text-brand-foreground shadow-sm"
                >
                    <AppLogoIcon class="h-5 w-5" />
                </div>

                <span class="text-xl font-bold tracking-tight text-foreground">
                    Gather
                </span>
            </Link>

            <!-- Navigation -->
            <div class="flex items-center gap-1 sm:gap-2">
                <nav aria-label="Main" class="hidden items-center gap-1 md:flex">
                    <Link
                        v-for="link in links"
                        :key="link.href"
                        :href="link.href"
                        :aria-current="isCurrent(link.href) ? 'page' : undefined"
                        class="rounded-full px-4 py-2.5 text-sm font-medium transition hover:bg-hover aria-[current=page]:font-semibold aria-[current=page]:text-brand-strong"
                    >
                        {{ link.label }}
                    </Link>
                </nav>

                <DropdownMenu v-if="user">
                    <DropdownMenuTrigger as-child>
                        <button
                            type="button"
                            class="flex items-center gap-3 rounded-lg px-2 py-2 text-left transition hover:bg-hover"
                            data-test="topbar-user-button"
                        >
                            <!-- The name would push the menu button off a phone screen. -->
                            <span class="flex items-center gap-3 max-sm:[&>div]:sr-only"><UserInfo :user="user" /></span>
                            <span class="sr-only">Account menu</span>

                            <ChevronsUpDown
                                class="size-4 shrink-0 text-muted-foreground"
                            />
                        </button>
                    </DropdownMenuTrigger>

                    <DropdownMenuContent
                        class="w-64 min-w-56 rounded-lg"
                        align="end"
                        :side-offset="8"
                    >
                        <UserMenuContent :user="user" />
                    </DropdownMenuContent>
                </DropdownMenu>

                <template v-else>
                    <Link
                        :href="login()"
                        class="rounded-full px-3 py-2.5 text-sm font-semibold text-foreground transition hover:bg-hover sm:px-4"
                    >
                        Log in
                    </Link>

                    <Link
                        :href="register()"
                        class="rounded-full bg-brand px-4 py-2.5 text-sm font-semibold text-brand-foreground shadow-sm transition hover:bg-brand-hover sm:px-5"
                    >
                        Sign up
                    </Link>
                </template>

                <button
                    ref="menuButton"
                    type="button"
                    class="rounded-lg p-2.5 text-foreground transition hover:bg-hover md:hidden"
                    :aria-expanded="open"
                    aria-controls="mobile-menu"
                    @click="open = !open"
                >
                    <span class="sr-only">{{ open ? 'Close menu' : 'Open menu' }}</span>
                    <component :is="open ? X : Menu" class="size-5" aria-hidden="true" />
                </button>
            </div>
        </div>

        <nav v-show="open" id="mobile-menu" aria-label="Main (mobile)" class="border-t border-line px-4 py-2 md:hidden">
            <Link
                v-for="link in links"
                :key="link.href"
                :href="link.href"
                :aria-current="isCurrent(link.href) ? 'page' : undefined"
                class="block rounded-lg px-3 py-3 font-medium text-foreground hover:bg-hover aria-[current=page]:text-brand-strong"
            >
                {{ link.label }}
            </Link>
        </nav>
    </header>
</template>
