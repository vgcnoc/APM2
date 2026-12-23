<?php

namespace App\Http\Controllers\Radius;

use App\Http\Controllers\Controller;
use App\Services\OntRemoteService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class OntRemoteController extends Controller
{
    public function open(Request $request, OntRemoteService $service): JsonResponse
    {
        abort_unless(OntRemoteService::permitted($request->user()), 403);
        $data = $request->validate(['session_id' => ['required', 'integer', 'min:1'], 'take_over' => ['sometimes', 'boolean']]);
        try {
            return response()->json($service->open((int) $data['session_id'], (int) $request->user()->id, (bool) ($data['take_over'] ?? false)));
        } catch (\RuntimeException $e) {
            if ($e instanceof HttpExceptionInterface || $e instanceof ModelNotFoundException) {
                throw $e;
            }
            report($e);

            return response()->json(['message' => 'Komunikasi API MikroTik gagal. Muat ulang dan periksa reservasi remote; jangan mengganti tujuan manual.'], 502);
        }
    }

    public function close(Request $request, OntRemoteService $service): JsonResponse
    {
        abort_unless(OntRemoteService::permitted($request->user()), 403);
        $data = $request->validate(['nas_id' => ['required', 'integer', 'min:1']]);
        try {
            $service->close((int) $data['nas_id'], (int) $request->user()->id);

            return response()->json(['message' => 'Remote ditutup.']);
        } catch (\RuntimeException $e) {
            if ($e instanceof HttpExceptionInterface || $e instanceof ModelNotFoundException) {
                throw $e;
            }
            report($e);

            return response()->json(['message' => 'Penutupan remote belum terkonfirmasi. Ulangi Tutup Remote atau nonaktifkan rule Vizbill ONT melalui Winbox.'], 502);
        }
    }
}
