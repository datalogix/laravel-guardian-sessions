<?php

return [

    /**
     * 📋 Tables.
     *
     * The authenticated sessions (`authenticated_sessions`), on the connection of Guardian's tables
     * (`guardian.database_connection`). Don't rename them after migrating: the rollback reads these names.
     */
    'tables' => [
        'authenticated_sessions' => 'guardian_authenticated_sessions',
    ],

    /**
     * 🧹 Pruning.
     *
     * `guardian:prune` deletes the sessions logged out and those idle for longer than twice `session.lifetime`.
     * A session logged in with "remember me" stays listed while its cookie may log it back in: it is deleted
     * once idle for longer than this many days, as long as Laravel's cookie lasts by default
     * (`--days=sessions=N` in place of it).
     */
    'prune' => [
        'remembered_sessions_days' => (int) env('GUARDIAN_PRUNE_REMEMBERED_SESSIONS_DAYS', 400),
    ],

];
