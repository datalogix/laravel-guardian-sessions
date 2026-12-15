<div class="space-y-6">
    <x-guardian::slot place="active-sessions.top" />

    <tk:section
        :title="__('Active sessions')"
        :subtitle="__('Where your account is logged in. Log out the sessions you don\'t recognize.')"
        :separator="false"
        title:level="1"
    >
        <tk:alert.session />
        <x-guardian::slot place="active-sessions.before" />

        <x-guardian::devices
            :items="$sessions"
            revoke="logout"
            revoke-all="logout"
            :revoke-label="__('Log out')"
            :revoke-all-label="__('Log out other sessions')"
            :revoke-confirm="__('Log out this session?')"
            :revoke-all-confirm="__('Log out all other sessions?')"
            :remembered-label="__('Remembered session')"
        />
    </tk:section>

    <x-guardian::slot place="active-sessions.after" />
</div>
