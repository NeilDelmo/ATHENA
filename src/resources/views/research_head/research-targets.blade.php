<x-app-layout>
    <x-slot name="header">
        <x-page-header title="Research targets" subtitle="Set annual research goals and allocate targets to each college." />
    </x-slot>

    <x-back-link wire:navigate href="{{ route('research_head.dashboard') }}">Back to dashboard</x-back-link>


    <livewire:research-target-board />
</x-app-layout>
