import { router } from '@inertiajs/react'
import { useState } from 'react'
import SignedInLayout from './components/SignedInLayout'
import Button from './components/Button'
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

interface Props {
    sessions: ActiveSession[]
    status: string | null
    endpoints: { 'destroy-others': string }
}

export default function ActiveSessions({ sessions, status, endpoints }: Props) {
    const t = useTranslator()

    const [busy, setBusy] = useState(false)

    function signOut(url: string, question: string) {
        if (window.confirm(question)) {
            router.delete(url, {
                preserveScroll: true,
                onStart: () => setBusy(true),
                onFinish: () => setBusy(false),
            })
        }
    }

    return (
        <SignedInLayout
            title={t('Active sessions')}
            description={t("Where your account is signed in. Sign out the sessions you don't recognize.")}
            status={status}
            wide
        >
            <ul className="divide-y divide-zinc-200 dark:divide-zinc-700">
                {sessions.map((session) => (
                    <li key={session.id} className="flex items-center justify-between gap-4 py-3 text-sm">
                        <div>
                            <p className="font-medium text-zinc-900 dark:text-zinc-100">{session.device ?? t('Unknown device')}</p>
                            <p className="text-zinc-600 dark:text-zinc-400">
                                {session.ip_address ?? t('Unknown IP')} ·{' '}
                                {session.current ? (
                                    t('This device')
                                ) : (
                                    session.last_active && <time title={session.last_active.at}>{session.last_active.ago}</time>
                                )}
                            </p>
                        </div>

                        {!session.current && (
                            <button
                                type="button"
                                disabled={busy}
                                className="text-red-600 underline underline-offset-4 hover:no-underline disabled:opacity-60 dark:text-red-400"
                                onClick={() => signOut(session.signOutUrl, t('Sign out this session?'))}
                            >
                                {t('Sign out')}
                            </button>
                        )}
                    </li>
                ))}
            </ul>

            {sessions.length > 1 && (
                <Button variant="secondary" processing={busy} onClick={() => signOut(endpoints['destroy-others'], t('Sign out all other sessions?'))}>
                    {t('Sign out other sessions')}
                </Button>
            )}
        </SignedInLayout>
    )
}
