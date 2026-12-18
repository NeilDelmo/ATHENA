<x-app-layout>
    <x-slot name="header"><x-page-header variant="hero" title="Research targets" subtitle="Your college’s annual targets, progress, and recorded accomplishments." />
    </x-slot>

    <x-back-link href="{{ route('research_secretary.dashboard') }}">Back to dashboard</x-back-link>

    <div class="secretary-workspace" data-secretary-workspace="targets"><livewire:research-target-board /></div>
</x-app-layout>
