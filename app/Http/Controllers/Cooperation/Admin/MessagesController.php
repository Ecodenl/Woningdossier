<?php

namespace App\Http\Controllers\Cooperation\Admin;

use Illuminate\View\View;
use App\Helpers\Hoomdossier;
use App\Helpers\RoleHelper;
use App\Http\Controllers\Controller;
use App\Http\Requests\Cooperation\Admin\MessageRequest;
use App\Models\Building;
use App\Models\Cooperation;
use App\Services\BuildingCoachStatusService;
use App\Services\PrivateMessageService;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\RedirectResponse;

class MessagesController extends Controller
{
    public function index(Cooperation $cooperation): View
    {
        if (Hoomdossier::user()->hasRoleAndIsCurrentRole(RoleHelper::ROLE_COACH)) {
            $connectedBuildingsByUserId = BuildingCoachStatusService::getConnectedBuildingsByUser(Hoomdossier::user());

            $buildings = Building::whereHas('privateMessages')->findMany(
                $connectedBuildingsByUserId->pluck('building_id')->all()
            );
        } else {
            // 'safest' method of retrieving the buildings for each message
            // retrieve all the buildings, for the current cooperation that have a private message
            $buildings = Building::hydrate($cooperation
                ->users()
                ->select('buildings.*')
                ->join('buildings', 'users.id', 'buildings.user_id')
                ->whereExists(function (Builder $query) {
                    $query->select('*')
                        ->from('private_messages')
                        ->whereRaw('buildings.id = private_messages.building_id');
                })->get()->toArray())->load(['privateMessages', 'user']);
        }

        return view('cooperation.admin.messages.index', compact('buildings'));
    }

    /**
     * Method that handles sending messages for the /admin section.
     */
    public function sendMessage(Cooperation $cooperation, MessageRequest $request): RedirectResponse
    {
        PrivateMessageService::create($request);

        return redirect()->back()->with('fragment', $request->input('fragment'));
    }
}
