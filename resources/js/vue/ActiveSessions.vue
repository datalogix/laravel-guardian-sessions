<script setup lang="ts">
import { router } from "@inertiajs/vue3";
import { ref } from "vue";
import AuthenticatedLayout from "./components/AuthenticatedLayout.vue";
import Button from "./components/Button.vue";
import { useTranslator } from "./components/useTranslator";

interface HumanTime {
    ago: string;
    at: string;
}

interface ActiveSession {
    id: number;
    device: string | null;
    ip_address: string | null;
    location: string | null;
    last_device: string | null;
    last_ip_address: string | null;
    last_location: string | null;
    remembered: boolean;
    created_at: string | null;
    logged_in: HumanTime | null;
    last_active_at: string | null;
    last_active: HumanTime | null;
    current: boolean;
    logoutUrl: string;
}

const t = useTranslator();

defineProps<{
    sessions: ActiveSession[];
    status: string | null;
    endpoints: { "destroy-others": string };
}>();

const busy = ref(false);

function logout(url: string, question: string) {
    if (window.confirm(question)) {
        router.delete(url, {
            preserveScroll: true,
            onStart: () => (busy.value = true),
            onFinish: () => (busy.value = false),
        });
    }
}
</script>

<template>
    <AuthenticatedLayout
        :title="t('Active sessions')"
        :description="
            t(
                'Where your account is logged in. Log out the sessions you don\'t recognize.',
            )
        "
        :status="status"
        wide
    >
        <ul class="divide-y divide-zinc-200 dark:divide-zinc-700">
            <li
                v-for="session in sessions"
                :key="session.id"
                class="flex items-center justify-between gap-4 py-3 text-sm"
            >
                <div>
                    <p class="font-medium text-zinc-900 dark:text-zinc-100">
                        {{ session.device ?? t("Unknown device") }}
                        <span
                            v-if="session.remembered"
                            class="ms-1 rounded bg-zinc-100 px-1.5 py-0.5 text-xs font-normal text-zinc-600 dark:bg-zinc-800 dark:text-zinc-400"
                            >{{ t("Remembered session") }}</span
                        >
                    </p>
                    <p class="text-zinc-600 dark:text-zinc-400">
                        {{ session.ip_address ?? t("Unknown IP")
                        }}<template v-if="session.location">
                            · {{ session.location }}</template
                        >
                        ·
                        <template v-if="session.current">{{
                            t("This device")
                        }}</template>
                        <time
                            v-else-if="session.last_active"
                            :title="session.last_active.at"
                            >{{ session.last_active.ago }}</time
                        >
                    </p>
                    <p class="text-xs text-zinc-500 dark:text-zinc-500">
                        <time
                            v-if="session.logged_in"
                            :title="session.logged_in.at"
                            >{{
                                t("Logged in :time", {
                                    time: session.logged_in.ago,
                                })
                            }}</time
                        >
                        <template
                            v-if="
                                session.last_ip_address &&
                                session.last_ip_address !== session.ip_address
                            "
                        >
                            ·
                            {{
                                t("Last active from :ip", {
                                    ip: session.last_location
                                        ? `${session.last_ip_address} · ${session.last_location}`
                                        : session.last_ip_address,
                                })
                            }}
                        </template>
                    </p>
                </div>

                <button
                    v-if="!session.current"
                    type="button"
                    :disabled="busy"
                    class="text-red-600 underline underline-offset-4 hover:no-underline disabled:opacity-60 dark:text-red-400"
                    @click="
                        logout(session.logoutUrl, t('Log out this session?'))
                    "
                >
                    {{ t("Log out") }}
                </button>
            </li>
        </ul>

        <Button
            v-if="sessions.length > 1"
            variant="secondary"
            :processing="busy"
            @click="
                logout(
                    endpoints['destroy-others'],
                    t('Log out all other sessions?'),
                )
            "
        >
            {{ t("Log out other sessions") }}
        </Button>
    </AuthenticatedLayout>
</template>
