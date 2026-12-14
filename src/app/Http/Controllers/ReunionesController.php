<?php

namespace App\Http\Controllers;

use App\Models\Reunion;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class ReunionesController extends Controller
{
    /** Panel: crear, en vivo e historial. */
    public function index()
    {
        return view('administracion.reuniones.index', [
            'enCurso'     => Reunion::where('estado', 'en_curso')->orderBy('iniciada_en')->get(),
            'programadas' => Reunion::where('estado', 'programada')->where('autorizada', true)
                                    ->orderByDesc('created_at')->get(),
            'historial'   => Reunion::whereIn('estado', ['finalizada', 'cancelada'])
                                    ->orderByDesc('finalizada_en')->orderByDesc('updated_at')
                                    ->limit(100)->get(),
        ]);
    }

    /** Datos en vivo para refrescar el panel sin recargar (JSON). */
    public function vivo()
    {
        $enCurso = Reunion::where('estado', 'en_curso')->orderBy('iniciada_en')->get();

        return response()->json([
            'salas'    => $enCurso->count(),
            'personas' => (int) $enCurso->sum('presentes'),
            'reuniones' => $enCurso->map(fn (Reunion $r) => [
                'id'          => $r->id,
                'titulo'      => $r->titulo,
                'slug'        => $r->slug,
                'presentes'   => $r->presentes,
                'pico'        => $r->pico,
                'iniciada_en' => optional($r->iniciada_en)->toIso8601String(),
            ])->values(),
        ]);
    }

    /** Alta de una reunión: genera slug + fecha + hash y la autoriza en el portero. */
    public function store(Request $request)
    {
        $data = $request->validate([
            'titulo' => ['required', 'string', 'max:120'],
        ]);

        $base  = Str::slug($data['titulo']) ?: 'reunion';
        $fecha = now()->format('Y-m-d');

        do {
            $hash = Str::lower(Str::random(4));
            $slug = "{$base}-{$fecha}-{$hash}";
        } while (Reunion::where('slug', $slug)->exists());

        $reunion = Reunion::create([
            'slug'       => $slug,
            'titulo'     => $data['titulo'],
            'url'        => config('simeet.base_url').'/'.$slug,
            'estado'     => 'programada',
            'autorizada' => true,
            'creada_por' => auth()->id(),
        ]);

        return redirect()->route('reuniones.index')
            ->with('success', "Reunión creada: {$reunion->titulo}.")
            ->with('nuevo_link', $reunion->url);
    }

    /** Dar de baja: deja de estar autorizada; el portero ya no permitirá abrirla. */
    public function baja($id)
    {
        $reunion = Reunion::findOrFail($id);

        if (in_array($reunion->estado, ['finalizada', 'cancelada'], true)) {
            return back()->with('error', 'Esa reunión ya no está activa.');
        }

        $enCurso = $reunion->estado === 'en_curso';

        $reunion->update(['autorizada' => false, 'estado' => 'cancelada']);

        return back()->with('success', $enCurso
            ? "Reunión dada de baja. Si hay gente dentro, podrá seguir hasta colgar, pero ya no se podrá reabrir el enlace."
            : "Reunión dada de baja: ya no se podrá abrir ese enlace.");
    }
}
