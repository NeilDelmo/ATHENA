<x-app-layout>
    <x-slot name="header">
        <x-page-header variant="hero" eyebrow="Research Coordinator" title="Coordinator dashboard"
            :subtitle="(\App\Models\User::COLLEGES[$coordinator->college] ?? $coordinator->college ?? 'College research').' · Research reporting and targets.'">
            <x-slot name="actions">
                <a href="{{ route('research_coordinator.reports.index') }}" class="dashboard-action">
                    <x-report-library-icon name="list" class="!h-5 !w-5" /> Open quarterly reporting
                </a>
            </x-slot>
        </x-page-header>
    </x-slot>

    <div class="role-dashboard" data-dashboard-palette="maroon-slate-white" data-coordinator-workspace="dashboard" data-dashboard-layout="office-overview">
        <section aria-label="College workload">
            <dl class="dashboard-metrics md:!grid-cols-1" data-dashboard-metrics>
                <x-dashboard-stat label="College members" :value="$memberCount" description="Faculty in your college directory" icon="college" />
            </dl>
        </section>

        <div class="grid gap-5 lg:grid-cols-2" aria-label="College work">
            <x-dashboard-shortcut title="Research targets" description="Track annual goals and recorded accomplishments."
                :href="route('research_coordinator.targets.index')" icon="calendar" action="View targets" />
            <x-dashboard-shortcut title="Faculty directory" description="Find contact details for faculty in your college."
                :href="route('research_coordinator.members.index')" icon="college" action="Open directory" />
        </div>
    </div>
</x-app-layout>
