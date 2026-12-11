<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Reunion;
use App\Models\ReunionEvento;
use Illuminate\Http\Request;

class SimeetReservaController extends Controller
{
    private const DURACION = 86400; // 24h: tope de validez que le informamos a Prosody.

    // Jitsi reenvía el campo "message" de una respuesta 4xx al usuario.
    private const MSG_NO_DISPONIBLE = 'La Reunión a la que estás intentando acceder no existe, verifica la dirección URL.';

    /** Compara el secreto de la URL con el configurado. */
    private function secretoOk(string $secret): bool
    {
        $esperado = (string) config('simeet.secret');
        return $esperado !== '' && hash_equals($esperado, $secret);
    }

    private function slugDe(string $name): string
    {
        // Prosody manda el JID de la sala (sala@conference.dominio) o el nombre pelón.
        $name = strtolower(trim($name));
        return str_contains($name, '@') ? substr($name, 0, strpos($name, '@')) : $name;
    }

    private function cuerpo(Reunion $r): array
    {
        return [
            'id'         => (string) $r->id,
            'name'       => $r->slug,
            'start_time' => optional($r->iniciada_en ?? $r->created_at)->toIso8601String(),
            'duration'   => self::DURACION,
            'mail_owner' => 'simeet@cclmichoacan.gob.mx',
        ];
    }

    /** POST /conference — el portero: ¿se puede abrir esta sala? */
    public function crear(Request $request, string $secret)
    {
        if (! $this->secretoOk($secret)) {
            return response()->json(['error' => 'forbidden'], 403);
        }

        $slug = $this->slugDe((string) $request->input('name'));
        $reunion = Reunion::where('slug', $slug)->first();

        if (! $reunion || ! $reunion->autorizada) {
            return response()->json(['message' => self::MSG_NO_DISPONIBLE], 403);
        }

        if ($reunion->estado === 'programada') {
            $reunion->update(['estado' => 'en_curso', 'iniciada_en' => now()]);
            ReunionEvento::create([
                'reunion_id' => $reunion->id, 'tipo' => 'inicio', 'ocurrio_en' => now(),
            ]);
        }

        return response()->json($this->cuerpo($reunion));
    }

    /** GET /conference/{id} — Prosody revalida una reserva existente. */
    public function ver(Request $request, string $secret, string $id)
    {
        if (! $this->secretoOk($secret)) {
            return response()->json(['error' => 'forbidden'], 403);
        }

        $reunion = Reunion::find((int) $id);

        if (! $reunion || ! $reunion->autorizada) {
            return response()->json(['message' => self::MSG_NO_DISPONIBLE], 403);
        }

        return response()->json($this->cuerpo($reunion));
    }

    /** DELETE /conference/{id} — la sala se cerró. */
    public function eliminar(Request $request, string $secret, string $id)
    {
        if (! $this->secretoOk($secret)) {
            return response()->json(['error' => 'forbidden'], 403);
        }

        $this->finalizar(Reunion::find((int) $id));

        return response()->json(['ok' => true]);
    }

    /** POST /evento — nuestro módulo de Prosody: entradas/salidas y cierre. */
    public function evento(Request $request)
    {
        if (! $this->secretoOk((string) $request->header('X-Simeet-Secret', ''))) {
            return response()->json(['error' => 'forbidden'], 403);
        }

        $data = $request->validate([
            'room'         => ['required', 'string', 'max:200'],
            'tipo'         => ['required', 'in:entro,salio,fin'],
            'participante' => ['nullable', 'string', 'max:120'],
        ]);

        $reunion = Reunion::where('slug', $this->slugDe($data['room']))->first();
        if (! $reunion) {
            return response()->json(['ok' => false], 204);
        }

        if ($data['tipo'] === 'entro') {
            $reunion->increment('total_entradas');
            $reunion->increment('presentes');
            if ($reunion->presentes > $reunion->pico) {
                $reunion->update(['pico' => $reunion->presentes]);
            }
            if ($reunion->estado === 'programada') {
                $reunion->update(['estado' => 'en_curso', 'iniciada_en' => $reunion->iniciada_en ?? now()]);
            }
            $this->log($reunion, 'entro', $data['participante'] ?? null);
        } elseif ($data['tipo'] === 'salio') {
            if ($reunion->presentes > 0) {
                $reunion->decrement('presentes');
            }
            $this->log($reunion, 'salio', $data['participante'] ?? null);
        } else { // fin
            $this->finalizar($reunion);
        }

        return response()->json(['ok' => true]);
    }

    private function finalizar(?Reunion $reunion): void
    {
        if (! $reunion || in_array($reunion->estado, ['finalizada', 'cancelada'], true)) {
            return;
        }

        $inicio   = $reunion->iniciada_en ?? $reunion->created_at;
        $duracion = $inicio ? (int) abs($inicio->diffInSeconds(now())) : null;

        $reunion->update([
            'estado'        => 'finalizada',
            'finalizada_en' => now(),
            'duracion_seg'  => $duracion,
            'presentes'     => 0,
        ]);

        ReunionEvento::create([
            'reunion_id' => $reunion->id, 'tipo' => 'fin', 'ocurrio_en' => now(),
        ]);
    }

    private function log(Reunion $reunion, string $tipo, ?string $participante): void
    {
        ReunionEvento::create([
            'reunion_id'   => $reunion->id,
            'tipo'         => $tipo,
            'participante' => $participante,
            'ocurrio_en'   => now(),
        ]);
    }
}
