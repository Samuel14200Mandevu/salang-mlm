<?php

namespace App\Http\Controllers;

use App\Http\Requests\StorePublicationRequest;
use App\Http\Requests\UpdatePublicationRequest;
use App\Models\Publication;
use App\Models\PublicationMedia;
use App\Services\CareerQualificationPublicationsSync;
use App\Services\PublicationMediaStorage;
use App\Services\PublicationMemberNotifier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;

class PublicationController extends Controller
{
    public function __construct(
        protected PublicationMediaStorage $mediaStorage,
        protected CareerQualificationPublicationsSync $careerPublicationsSync,
        protected PublicationMemberNotifier $publicationNotifier
    ) {
        $this->middleware('role:admin|it_manager')->only([
            'create', 'store', 'edit', 'update', 'destroy', 'deleteMedia',
        ]);
    }

    public function index(Request $request)
    {
        $this->authorize('viewAny', Publication::class);

        if (Schema::hasTable('publications')) {
            $this->careerPublicationsSync->sync();
        }

        $user = Auth::user();
        $query = Publication::query()
            ->with(['user', 'medias'])
            ->latest();

        if (! $user->hasSupervisionAccess()) {
            $query->published();
        }

        if ($request->filled('type') && in_array($request->type, [Publication::TYPE_EVENT, Publication::TYPE_PROMOTION], true)) {
            $query->where('type', $request->type);
        }

        if ($request->boolean('active')) {
            $query->active();
        }

        $q = trim((string) $request->get('q', ''));
        if ($q !== '') {
            $like = '%'.$q.'%';
            $query->where(function ($builder) use ($like) {
                $builder
                    ->where('title', 'like', $like)
                    ->orWhere('description', 'like', $like);
            });
        }

        $publications = $query->paginate(12)->withQueryString();

        $servicesFeaturedPublications = collect();
        if (! $user->hasSupervisionAccess()) {
            $servicesFeaturedPublications = Publication::query()
                ->active()
                ->with('medias')
                ->orderByRaw("CASE WHEN title LIKE 'Bonus carrière%' THEN 0 ELSE 1 END")
                ->latest()
                ->limit(12)
                ->get();
        }

        return view('publications.index', [
            'publications' => $publications,
            'isSupervision' => $user->hasSupervisionAccess(),
            'typeFilter' => $request->get('type'),
            'activeFilter' => $request->boolean('active'),
            'q' => $q,
            'servicesFeaturedPublications' => $servicesFeaturedPublications,
        ]);
    }

    public function create()
    {
        $this->authorize('create', Publication::class);

        return view('publications.create');
    }

    public function store(StorePublicationRequest $request)
    {
        $data = $request->validated();
        unset($data['medias']);

        $publication = Publication::create([
            ...$data,
            'user_id' => Auth::id(),
            'is_published' => $request->boolean('is_published', true),
        ]);

        if ($request->hasFile('medias')) {
            $this->mediaStorage->storeMany($publication, $request->file('medias'));
        }

        if ($publication->is_published) {
            $this->publicationNotifier->queueNotifyAllMembers($publication);
        }

        $redirectTo = route('publications.show', $publication);

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'ok' => true,
                'message' => 'Publication créée.',
                'redirect' => $redirectTo,
            ]);
        }

        return redirect($redirectTo)->with('success', 'Publication créée.');
    }

    public function show(Publication $publication)
    {
        $this->authorize('view', $publication);

        $publication->load(['user', 'medias']);

        return view('publications.show', [
            'publication' => $publication,
            'isSupervision' => Auth::user()->hasSupervisionAccess(),
        ]);
    }

    public function edit(Publication $publication)
    {
        $this->authorize('update', $publication);

        $publication->load('medias');

        return view('publications.edit', compact('publication'));
    }

    public function update(UpdatePublicationRequest $request, Publication $publication)
    {
        $data = $request->validated();
        unset($data['medias']);

        $wasPublished = (bool) $publication->is_published;

        $publication->update([
            ...$data,
            'is_published' => $request->boolean('is_published', $publication->is_published),
        ]);

        if ($request->hasFile('medias')) {
            $this->mediaStorage->storeMany($publication, $request->file('medias'));
        }

        if (! $wasPublished && $publication->is_published) {
            $this->publicationNotifier->queueNotifyAllMembers($publication);
        }

        $redirectTo = route('publications.show', $publication);

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'ok' => true,
                'message' => 'Publication mise à jour.',
                'redirect' => $redirectTo,
            ]);
        }

        return redirect($redirectTo)->with('success', 'Publication mise à jour.');
    }

    public function destroy(Publication $publication)
    {
        $this->authorize('delete', $publication);

        $publication->delete();

        return redirect()
            ->route('publications.index')
            ->with('success', 'Publication supprimée.');
    }

    public function deleteMedia(PublicationMedia $media)
    {
        $publication = $media->publication;
        // Autoriser via la publication (pas PublicationMedia → pas de policy dédiée → 403).
        $this->authorize('update', $publication);

        $media->delete();

        return redirect()
            ->route('publications.edit', $publication)
            ->with('success', 'Média supprimé.');
    }
}
