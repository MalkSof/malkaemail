<?php

namespace App\Http\Controllers;

use App\Admin\CompanyControl;
use App\Http\Requests\StoreAccessRequest;
use App\Models\AccessRequest;
use App\Notifications\Admin\AdminAlert;
use Illuminate\Http\RedirectResponse;

class AccessRequestController extends Controller
{
    public function store(StoreAccessRequest $request): RedirectResponse
    {
        // The answer is the same if the email already asked, and what it said first is kept.
        $access = AccessRequest::firstOrCreate(
            $request->safe()->only('email'),
            $request->safe()->only(['company', 'message', 'locale']),
        );

        if ($access->wasRecentlyCreated) {
            CompanyControl::alertAdmins(new AdminAlert('access'));
        }

        return redirect()->to(LandingController::url($request->validated('locale')).'#access')->with('access', true);
    }
}
