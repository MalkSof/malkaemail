<?php

namespace App\Http\Controllers\Content;

use App\Email\Personalizer;
use App\Email\Starters;
use App\Enums\AuditAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Content\StoreTemplateRequest;
use App\Http\Requests\Content\UpdateTemplateRequest;
use App\Models\Media;
use App\Models\Team;
use App\Models\Template;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class TemplateController extends Controller
{
    public function __construct(private AuditLogger $audit) {}

    public function index(Request $request, Team $currentTeam): Response
    {
        Gate::authorize('viewContent', $currentTeam);

        return Inertia::render('templates/Index', [
            'templates' => Template::latest('updated_at')->get(['id', 'name', 'updated_at'])->map(fn (Template $template): array => [
                'id' => $template->id, 'name' => $template->name, 'date' => $template->updated_at->toISOString(),
            ]),
            'images' => Media::latest('id')->limit(500)->get()->map(MediaController::summary(...)),
            'starters' => Starters::options(),
            'canManage' => $request->user()->can('manageContent', $currentTeam),
        ]);
    }

    public function store(StoreTemplateRequest $request, Team $currentTeam): RedirectResponse
    {
        $template = Template::create([
            'name' => $request->validated('name'),
            'mjml' => Starters::mjml($request->validated('starter'), app()->getLocale()),
        ]);
        $this->audit->record(AuditAction::TemplateCreated, $currentTeam, properties: ['summary' => $template->name]);

        return to_route('templates.edit', [$currentTeam, $template]);
    }

    public function edit(Team $currentTeam, Template $template): Response
    {
        Gate::authorize('manageContent', $currentTeam);

        return Inertia::render('templates/Edit', [
            'template' => $template->only('id', 'name', 'mjml'),
            'variables' => Personalizer::variables(),
        ]);
    }

    public function update(UpdateTemplateRequest $request, Team $currentTeam, Template $template): RedirectResponse
    {
        $email = $request->compile();
        $template->update(['name' => $request->validated('name'), 'mjml' => $email->mjml]);
        $this->audit->record(AuditAction::TemplateUpdated, $currentTeam, properties: ['summary' => $template->name]);

        Inertia::flash('toast', $email->isClippedByGmail()
            ? ['type' => 'warning', 'message' => __('Saved, but it is so long that Gmail will cut it. Shorten it.')]
            : ['type' => 'success', 'message' => __('Changes saved.')]);

        return to_route('templates.edit', [$currentTeam, $template]);
    }

    public function duplicate(Team $currentTeam, Template $template): RedirectResponse
    {
        Gate::authorize('manageContent', $currentTeam);

        $copy = Template::create([
            'name' => mb_substr(__('Copy of :name', ['name' => $template->name]), 0, 100),
            'mjml' => $template->mjml,
        ]);
        $this->audit->record(AuditAction::TemplateCreated, $currentTeam, properties: ['summary' => $copy->name]);

        return to_route('templates.edit', [$currentTeam, $copy]);
    }

    public function destroy(Team $currentTeam, Template $template): RedirectResponse
    {
        Gate::authorize('manageContent', $currentTeam);

        $template->delete();
        $this->audit->record(AuditAction::TemplateDeleted, $currentTeam, properties: ['summary' => $template->name]);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Template deleted.')]);

        return to_route('templates.index', $currentTeam);
    }
}
