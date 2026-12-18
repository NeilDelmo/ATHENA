<x-app-layout>
    @php($canUseResearcherTools = Auth::user()->isUsingWorkspace('faculty_researcher'))

    <x-slot name="header">
        <x-page-header class="athena-readable" title="Research Support" />
    </x-slot>

    @if (Auth::user()->isUsingWorkspace(['faculty', 'faculty_researcher']))
        @include('faculty.research_support.tools')
    @endif
</x-app-layout>
