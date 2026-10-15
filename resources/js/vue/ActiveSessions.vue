<script setup lang="ts">
import { router } from '@inertiajs/vue3'
import { ref } from 'vue'
import SignedInLayout from './components/SignedInLayout.vue'
import Button from './components/Button.vue'
import { useTranslator } from './components/translate'

interface HumanTime {
    ago: string
    at: string
}

interface ActiveSession {
    id: number
    device: string | null
    ip_address: string | null
    last_active_at: string | null
    last_active: HumanTime | null
    current: boolean
    signOutUrl: string
}

const t = useTranslator()

defineProps<{
    sessions: ActiveSession[]
    status: string | null
    endpoints: { 'destroy-others': string }
}>()

const busy = ref(false)

function signOut(url: string, question: string) {
    if (window.confirm(question)) {
        router.delete(url, {
            preserveScroll: true,
            onStart: () => (busy.value = true),
            onFinish: () => (busy.value = false),
        })
    }
}
</script>

<template>
    <SignedInLayout
        :title="t('Active sessions')"
        :description="t('Where your account is signed in. Sign out the sessions you don\'t recognize.')"
        :status="status"
        wide
    >
        <ul class="divide-y divide-zinc-200 dark:divide-zinc-700">
            <li v-for="session in sessions" :key="session.id" class="flex items-center justify-between gap-4 py-3 text-sm">
                <div>
                    <p class="font-medium text-zinc-900 dark:text-zinc-100">{{ session.device ?? t('Unknown device') }}</p>
                    <p class="text-zinc-600 dark:text-zinc-400">
                        {{ session.ip_address ?? t('Unknown IP') }} ·
                        <template v-if="session.current">{{ t('This device') }}</template>
                        <time v-else-if="session.last_active" :title="session.last_active.at">{{ session.last_active.ago }}</time>
                    </p>
                </div>

                <button
                    v-if="!session.current"
                    type="button"
                    :disabled="busy"
                    class="text-red-600 underline underline-offset-4 hover:no-underline disabled:opacity-60 dark:text-red-400"
                    @click="signOut(session.signOutUrl, t('Sign out this session?'))"
                >
                    {{ t('Sign out') }}
                </button>
            </li>
        </ul>

        <Button
            v-if="sessions.length > 1"
            variant="secondary"
            :processing="busy"
            @click="signOut(endpoints['destroy-others'], t('Sign out all other sessions?'))"
        >
            {{ t('Sign out other sessions') }}
        </Button>
    </SignedInLayout>
</template>
