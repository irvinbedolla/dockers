@extends('layouts.app')
@section('title', 'Reuniones')

@php
    function simeet_dur($seg) {
        if ($seg === null) return '—';
        $h = intdiv($seg, 3600); $m = intdiv($seg % 3600, 60);
        if ($h > 0) return $h.'h '.$m.'m';
        if ($m > 0) return $m.'m';
        return $seg.'s';
    }
@endphp

@section('page_css')
<style>
    .rm-tiles { display:flex; gap:14px; flex-wrap:wrap; margin-bottom:18px; }
    .rm-tile { flex:1 1 180px; border:1px solid #E3E8E8; border-radius:12px; padding:16px 18px; background:#fff; }
    .rm-tile .n { font-size:30px; font-weight:700; color:#496163; line-height:1; }
    .rm-tile .t { font-size:12.5px; color:#7B8A8B; margin-top:4px; }
    .rm-link { font-family:ui-monospace,Menlo,Consolas,monospace; font-size:12px; color:#496163; word-break:break-all; }
    .rm-dot { display:inline-block; width:8px; height:8px; border-radius:50%; background:#2e9e5b; margin-right:6px; vertical-align:middle; }
    .card-title-ccl { color:#496163; font-weight:600; }

    /* Toast "Enlace copiado": baja desde arriba y se oculta solo */
    .rm-toast {
        position: fixed; top: 0; left: 50%;
        transform: translate(-50%, -140%);
        background: #496163; color: #fff;
        padding: 11px 20px; border-radius: 0 0 14px 14px;
        font-size: 14px; font-weight: 600;
        box-shadow: 0 8px 22px rgba(0,0,0,.20);
        z-index: 2000; opacity: 0;
        display: flex; align-items: center; gap: 8px;
        transition: transform .35s cubic-bezier(.2,.8,.2,1), opacity .35s ease;
    }
    .rm-toast.visible { transform: translate(-50%, 0); opacity: 1; }
    .rm-copiado { color: #2e9e5b !important; border-color: #2e9e5b !important; }
    @media (prefers-reduced-motion: reduce) { .rm-toast { transition: opacity .2s ease; } }
</style>
@endsection

@section('content')
<section class="section">
    <div class="section-header d-flex justify-content-between align-items-center">
        <div>
            <h3 class="page__heading mb-0">Reuniones</h3>
            <a href="{{ route('configuracion') }}" class="text-decoration-none small" style="color:#829A9C;">
                <i class="bi bi-arrow-left"></i> Volver a Administración
            </a>
        </div>
    </div>

    <div class="section-body">

        @if(session('success'))
            <div class="alert alert-success alert-dismissible fade show" role="alert">
                {{ session('success') }}
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        @endif
        @if(session('error'))
            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                {{ session('error') }}
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        @endif
        @error('titulo')
            <div class="alert alert-dark alert-dismissible fade show" role="alert">
                {{ $message }}
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        @enderror

        {{-- Enlace recién creado, listo para copiar --}}
        @if(session('nuevo_link'))
            <div class="alert alert-light border" role="alert">
                <div class="mb-2"><strong>Enlace de la reunión:</strong></div>
                <div class="d-flex align-items-center gap-2 flex-wrap">
                    <span class="rm-link">{{ session('nuevo_link') }}</span>
                    <button class="btn btn-sm btn-outline-secondary" onclick="rmCopiar('{{ session('nuevo_link') }}', this)">
                        <i class="bi bi-clipboard"></i> Copiar
                    </button>
                </div>
            </div>
        @endif

        {{-- Tiles en vivo --}}
        <div class="rm-tiles">
            <div class="rm-tile"><div class="n" id="rm-salas">{{ $enCurso->count() }}</div><div class="t">Reuniones activas</div></div>
            <div class="rm-tile"><div class="n" id="rm-personas">{{ $enCurso->sum('presentes') }}</div><div class="t">Personas conectadas</div></div>
        </div>

        {{-- Crear --}}
        <div class="card mb-4">
            <div class="card-body">
                <h5 class="card-title-ccl mb-3">Crear reunión</h5>
                <form method="POST" action="{{ route('reuniones.crear') }}" class="row g-2 align-items-end">
                    @csrf
                    <div class="col-md-8">
                        <label class="form-label small text-muted">Título</label>
                        <input type="text" name="titulo" class="form-control" maxlength="120"
                               placeholder="Ej. Junta de Consejo CCL" value="{{ old('titulo') }}" required>
                    </div>
                    <div class="col-md-4">
                        <button type="submit" class="btn w-100" style="background:#496163;color:#fff;">
                            <i class="bi bi-camera-video"></i> Generar enlace
                        </button>
                    </div>
                </form>
                <p class="text-muted small mt-2 mb-0">
                    Se crea un enlace abierto (sin iniciar sesión) que solo funciona porque tú lo autorizas aquí.
                </p>
            </div>
        </div>

        {{-- En curso --}}
        <div class="card mb-4">
            <div class="card-body">
                <h5 class="card-title-ccl mb-3"><span class="rm-dot"></span>En curso</h5>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead><tr>
                            <th>Reunión</th><th class="text-center">Conectados</th>
                            <th class="text-center">Pico</th><th class="text-center">Tiempo</th><th></th>
                        </tr></thead>
                        <tbody id="rm-encurso">
                            @forelse($enCurso as $r)
                                <tr data-id="{{ $r->id }}" data-inicio="{{ optional($r->iniciada_en)->toIso8601String() }}">
                                    <td>{{ $r->titulo }}<br><span class="rm-link">{{ $r->slug }}</span></td>
                                    <td class="text-center rm-presentes">{{ $r->presentes }}</td>
                                    <td class="text-center rm-pico">{{ $r->pico }}</td>
                                    <td class="text-center rm-tiempo">—</td>
                                    <td class="text-end">
                                        <button class="btn btn-sm btn-outline-secondary" onclick="rmCopiar('{{ $r->url }}', this)">
                                            <i class="bi bi-clipboard"></i>
                                        </button>
                                    </td>
                                </tr>
                            @empty
                                <tr id="rm-encurso-vacio"><td colspan="5" class="text-muted text-center py-3">No hay reuniones en curso.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        {{-- Programadas / autorizadas --}}
        <div class="card mb-4">
            <div class="card-body">
                <h5 class="card-title-ccl mb-3">Enlaces activos</h5>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead><tr><th>Reunión</th><th>Enlace</th><th>Creada</th><th></th></tr></thead>
                        <tbody>
                            @forelse($programadas as $r)
                                <tr>
                                    <td>{{ $r->titulo }}</td>
                                    <td><span class="rm-link">{{ $r->url }}</span></td>
                                    <td class="small text-muted">{{ optional($r->creador)->name ?? '—' }}<br>{{ $r->created_at->format('d/m/Y H:i') }}</td>
                                    <td class="text-end text-nowrap">
                                        <button class="btn btn-sm btn-outline-secondary" onclick="rmCopiar('{{ $r->url }}', this)">
                                            <i class="bi bi-clipboard"></i> Copiar
                                        </button>
                                        <form method="POST" action="{{ route('reuniones.baja', $r->id) }}" class="d-inline" onsubmit="return rmBaja(event, this)">
                                            @csrf @method('DELETE')
                                            <button type="submit" class="btn btn-sm btn-outline-danger"><i class="bi bi-slash-circle"></i> Baja</button>
                                        </form>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="text-muted text-center py-3">Sin enlaces activos.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        {{-- Historial --}}
        <div class="card">
            <div class="card-body">
                <h5 class="card-title-ccl mb-3">Historial</h5>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead><tr><th>Reunión</th><th class="text-center">Duración</th><th class="text-center">Total entraron</th><th class="text-center">Pico</th><th>Terminó</th></tr></thead>
                        <tbody>
                            @forelse($historial as $r)
                                <tr>
                                    <td>{{ $r->titulo }}
                                        @if($r->estado === 'cancelada')<span class="badge bg-secondary ms-1">dada de baja</span>@endif
                                    </td>
                                    <td class="text-center">{{ simeet_dur($r->duracion_seg) }}</td>
                                    <td class="text-center">{{ $r->total_entradas }}</td>
                                    <td class="text-center">{{ $r->pico }}</td>
                                    <td class="small text-muted">{{ optional($r->finalizada_en)->format('d/m/Y H:i') ?? '—' }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="text-muted text-center py-3">Todavía no hay reuniones terminadas.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

    </div>
</section>
@endsection

@section('page_js')
<script>
function rmToast(msg) {
    let t = document.getElementById('rm-toast');
    if (!t) {
        t = document.createElement('div');
        t.id = 'rm-toast';
        t.className = 'rm-toast';
        document.body.appendChild(t);
    }
    t.innerHTML = '<i class="bi bi-check-circle-fill"></i> ' + msg;
    t.classList.remove('visible');
    void t.offsetWidth;            // reinicia la animacion si se copia seguido
    t.classList.add('visible');
    clearTimeout(t._timer);
    t._timer = setTimeout(() => t.classList.remove('visible'), 2000);
}

function rmCopiar(txt, btn) {
    navigator.clipboard.writeText(txt).then(() => {
        rmToast('Enlace copiado');
        if (btn) {
            const prev = btn.innerHTML;
            const soloIcono = btn.textContent.trim() === '';
            btn.classList.add('rm-copiado');
            btn.disabled = true;
            btn.innerHTML = soloIcono
                ? '<i class="bi bi-check-lg"></i>'
                : '<i class="bi bi-check-lg"></i> Copiado';
            setTimeout(() => {
                btn.innerHTML = prev;
                btn.classList.remove('rm-copiado');
                btn.disabled = false;
            }, 2000);
        }
    });
}

function rmBaja(e, form) {
    e.preventDefault();
    Swal.fire({
        title:'¿Dar de baja esta reunión?',
        text:'El enlace dejará de funcionar.',
        icon:'warning', showCancelButton:true,
        confirmButtonColor:'#496163', cancelButtonColor:'#829A9C',
        confirmButtonText:'Sí, dar de baja', cancelButtonText:'Cancelar'
    }).then(r => { if (r.isConfirmed) form.submit(); });
    return false;
}

function rmTiempo(iso) {
    if (!iso) return '—';
    let s = Math.max(0, Math.floor((Date.now() - new Date(iso).getTime()) / 1000));
    let h = Math.floor(s/3600), m = Math.floor((s%3600)/60);
    return h > 0 ? (h+'h '+m+'m') : (m > 0 ? (m+'m') : (s+'s'));
}

async function rmVivo() {
    try {
        const res = await fetch('{{ route('reuniones.vivo') }}', { headers: { 'Accept':'application/json' } });
        if (!res.ok) return;
        const data = await res.json();
        document.getElementById('rm-salas').textContent = data.salas;
        document.getElementById('rm-personas').textContent = data.personas;
        const mapa = {}; data.reuniones.forEach(r => mapa[r.id] = r);
        document.querySelectorAll('#rm-encurso tr[data-id]').forEach(tr => {
            const r = mapa[tr.dataset.id];
            if (r) {
                tr.querySelector('.rm-presentes').textContent = r.presentes;
                tr.querySelector('.rm-pico').textContent = r.pico;
                tr.querySelector('.rm-tiempo').textContent = rmTiempo(r.iniciada_en);
            }
        });
    } catch (e) { /* silencioso */ }
}
document.querySelectorAll('#rm-encurso tr[data-id]').forEach(tr => {
    tr.querySelector('.rm-tiempo').textContent = rmTiempo(tr.dataset.inicio);
});
setInterval(rmVivo, 15000);
setInterval(() => {
    document.querySelectorAll('#rm-encurso tr[data-id]').forEach(tr => {
        tr.querySelector('.rm-tiempo').textContent = rmTiempo(tr.dataset.inicio);
    });
}, 30000);
</script>
@endsection
