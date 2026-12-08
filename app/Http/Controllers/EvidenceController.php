<?php

namespace App\Http\Controllers;

use App\Models\EvidenceFile;
use App\Models\Run;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Serves private evidence files to authorised users only.
 *
 * Evidence lives on the private disk, so it is never linkable by URL alone.
 * Access is granted to staff (audit/evidence.view), to the judge who uploaded
 * the file, and to any judge or operator actively assigned to the run's arena.
 *
 * A coach is deliberately **not** allowed, even for their own school's team:
 * a judge's photo is an internal verification aid, not a public result.
 */
class EvidenceController extends Controller
{
    public function show(Request $request, EvidenceFile $evidence): StreamedResponse
    {
        abort_unless($this->canView($request->user(), $evidence), 403);

        abort_unless(Storage::disk($evidence->disk)->exists($evidence->path), 404, 'Berkas bukti tidak ditemukan.');

        return Storage::disk($evidence->disk)->response(
            $evidence->path,
            $evidence->original_name ?: basename($evidence->path),
            ['Content-Type' => $evidence->mime_type ?: 'application/octet-stream'],
        );
    }

    private function canView(User $user, EvidenceFile $evidence): bool
    {
        // Global oversight (Chief Judge, Super Admin, Event Admin).
        if ($user->hasAnyPermission(['audit.view', 'evidence.view'])) {
            return true;
        }

        // The judge who uploaded it always keeps access to their own evidence.
        if ($evidence->uploaded_by === $user->id) {
            return true;
        }

        $run = Run::find($evidence->run_id);

        if (! $run) {
            return false;
        }

        // Assigned arena staff (judge / operator). A coach has no arena
        // assignment, so this branch never grants them access.
        return $user->arenaAssignments()
            ->where('arena_id', $run->arena_id)
            ->where('is_active', true)
            ->exists();
    }

    /**
     * Shared upload helper used by the judge and operator flows.
     *
     * @return array<string, mixed>|null
     */
    public static function store(Request $request, Run $run, ?int $scoreId = null): ?EvidenceFile
    {
        if (! $request->hasFile('evidence_file')) {
            return null;
        }

        $file = $request->file('evidence_file');

        $path = $file->store('evidence/'.now()->format('Y/m'), 'local');

        return EvidenceFile::create([
            'uuid' => (string) Str::uuid(),
            'run_id' => $run->id,
            'score_id' => $scoreId,
            'uploaded_by' => $request->user()->id,
            'disk' => 'local',
            'path' => $path,
            'original_name' => $file->getClientOriginalName(),
            'mime_type' => $file->getClientMimeType(),
            'size_bytes' => $file->getSize(),
            'kind' => $request->input('evidence_kind', 'photo'),
            'caption' => $request->input('evidence_caption'),
        ]);
    }
}
