import { router } from "@inertiajs/react";
import { useState } from "react";
import AuthenticatedLayout from "./components/AuthenticatedLayout";
import Button from "./components/Button";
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

interface Props {
    sessions: ActiveSession[];
    status: string | null;
    endpoints: { "destroy-others": string };
}

export default function ActiveSessions({ sessions, status, endpoints }: Props) {
    const t = useTranslator();

    const [busy, setBusy] = useState(false);

    function logout(url: string, question: string) {
        if (window.confirm(question)) {
            router.delete(url, {
                preserveScroll: true,
                onStart: () => setBusy(true),
                onFinish: () => setBusy(false),
            });
        }
    }

    return (
        <AuthenticatedLayout
            title={t("Active sessions")}
            description={t(
                "Where your account is logged in. Log out the sessions you don't recognize.",
            )}
            status={status}
            wide
        >
            <ul className="divide-y divide-zinc-200 dark:divide-zinc-700">
                {sessions.map((session) => (
                    <li
                        key={session.id}
                        className="flex items-center justify-between gap-4 py-3 text-sm"
                    >
                        <div>
                            <p className="font-medium text-zinc-900 dark:text-zinc-100">
                                {session.device ?? t("Unknown device")}
                                {session.remembered && (
                                    <span className="ms-1 rounded bg-zinc-100 px-1.5 py-0.5 text-xs font-normal text-zinc-600 dark:bg-zinc-800 dark:text-zinc-400">
                                        {t("Remembered session")}
                                    </span>
                                )}
                            </p>
                            <p className="text-zinc-600 dark:text-zinc-400">
                                {session.ip_address ?? t("Unknown IP")}
                                {session.location &&
                                    ` · ${session.location}`} ·{" "}
                                {session.current
                                    ? t("This device")
                                    : session.last_active && (
                                          <time title={session.last_active.at}>
                                              {session.last_active.ago}
                                          </time>
                                      )}
                            </p>
                            <p className="text-xs text-zinc-500 dark:text-zinc-500">
                                {session.logged_in && (
                                    <time title={session.logged_in.at}>
                                        {t("Logged in :time", {
                                            time: session.logged_in.ago,
                                        })}
                                    </time>
                                )}
                                {session.last_ip_address &&
                                    session.last_ip_address !==
                                        session.ip_address &&
                                    ` · ${t("Last active from :ip", { ip: session.last_location ? `${session.last_ip_address} · ${session.last_location}` : session.last_ip_address })}`}
                            </p>
                        </div>

                        {!session.current && (
                            <button
                                type="button"
                                disabled={busy}
                                className="text-red-600 underline underline-offset-4 hover:no-underline disabled:opacity-60 dark:text-red-400"
                                onClick={() =>
                                    logout(
                                        session.logoutUrl,
                                        t("Log out this session?"),
                                    )
                                }
                            >
                                {t("Log out")}
                            </button>
                        )}
                    </li>
                ))}
            </ul>

            {sessions.length > 1 && (
                <Button
                    variant="secondary"
                    processing={busy}
                    onClick={() =>
                        logout(
                            endpoints["destroy-others"],
                            t("Log out all other sessions?"),
                        )
                    }
                >
                    {t("Log out other sessions")}
                </Button>
            )}
        </AuthenticatedLayout>
    );
}
