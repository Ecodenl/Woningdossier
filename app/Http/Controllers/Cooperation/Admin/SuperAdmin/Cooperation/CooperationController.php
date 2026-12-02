<?php

namespace App\Http\Controllers\Cooperation\Admin\SuperAdmin\Cooperation;

use Illuminate\Routing\Attributes\Controllers\Authorize;
use App\Jobs\DestroyCooperation;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Illuminate\Http\RedirectResponse;
use App\Http\Controllers\Controller;
use App\Models\Cooperation;

class CooperationController extends Controller
{
    public function index(Cooperation $currentCooperation): View
    {
        $cooperations = Cooperation::all();

        return view('cooperation.admin.super-admin.cooperations.index', compact('cooperations', 'currentCooperation'));
    }

    #[Authorize('create', Cooperation::class)]
    public function create(): View
    {
        return view('cooperation.admin.super-admin.cooperations.create');
    }

    #[Authorize('update', 'cooperationToEdit')]
    public function edit(Cooperation $cooperation, Cooperation $cooperationToEdit): View
    {
        return view('cooperation.admin.super-admin.cooperations.edit', compact('cooperationToEdit'));
    }

    #[Authorize('delete', 'cooperationToDestroy')]
    public function destroy(Cooperation $cooperation, Cooperation $cooperationToDestroy): RedirectResponse
    {
        // Soft delete.
        $cooperationToDestroy->delete();

        // Dispatch job to handle the rest.
        DestroyCooperation::dispatch($cooperationToDestroy);

        return to_route('cooperation.admin.super-admin.cooperations.index')
            ->with('success', __('cooperation/admin/super-admin/cooperations.destroy.success'));
    }
}
