<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ResearchCoordinatorController extends Controller
{
    public function index(Request $request): View
    {
        $coordinator = $request->user();
        $memberCount = $this->membersQuery($coordinator)->count();

        return view('research_coordinator.dashboard', [
            'coordinator' => $coordinator,
            'memberCount' => $memberCount,
        ]);
    }

    public function members(Request $request): View
    {
        $coordinator = $request->user();

        $filters = $request->validate(['q' => ['nullable', 'string', 'max:200']]);
        $query = $this->membersQuery($coordinator);
        $memberCount = (clone $query)->count();
        if (filled($filters['q'] ?? null)) {
            $search = '%'.trim($filters['q']).'%';
            $query->where(fn (Builder $query): Builder => $query->where('name', 'like', $search)->orWhere('email', 'like', $search));
        }
        $members = $query->paginate(20)->withQueryString();

        return view('research_coordinator.faculty-members', [
            'coordinator' => $coordinator,
            'members' => $members,
            'memberCount' => $memberCount,
        ]);
    }

    private function membersQuery(User $coordinator): Builder
    {
        return User::query()
            ->select(['id', 'name', 'email', 'avatar'])
            ->when(
                $coordinator->college,
                fn ($query) => $query->where('college', $coordinator->college)->whereKeyNot($coordinator->getKey()),
                fn ($query) => $query->whereKey(-1),
            )
            ->orderBy('name');
    }
}
