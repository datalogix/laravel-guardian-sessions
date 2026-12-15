<x-guardian::card
    page="active-sessions"
    :title="__('Active sessions')"
    :description="__('Where your account is logged in. Log out the sessions you don\'t recognize.')"
    wide
>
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
</x-guardian::card>
