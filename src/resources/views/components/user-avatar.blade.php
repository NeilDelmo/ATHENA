@props(['user'])

@php
    $initial = Str::of($user->name)->trim()->substr(0, 1)->upper()->value() ?: '?';
@endphp

<div
    role="img"
    aria-label="Profile photo for {{ $user->name }}"
    data-user-avatar
    {{ $attributes->class(['relative inline-flex shrink-0 items-center justify-center overflow-hidden font-black uppercase text-white']) }}
>
    <span aria-hidden="true" class="flex h-full w-full items-center justify-center">{{ $initial }}</span>

    @if (filled($user->avatar))
        <img
            x-data="{ avatarFailed: $el.complete && $el.naturalWidth === 0 }"
            x-show="! avatarFailed"
            x-on:error="avatarFailed = true"
            x-on:load="avatarFailed = false"
            x-on:retry-avatar.stop.once.debounce.1500ms="if (avatarFailed && $el.isConnected) $el.src = $el.src"
            x-effect="if (avatarFailed) $dispatch('retry-avatar')"
            referrerpolicy="no-referrer"
            src="{{ $user->avatar }}"
            alt=""
            class="absolute inset-0 h-full w-full object-cover"
            data-user-avatar-image
        >
    @endif
</div>
