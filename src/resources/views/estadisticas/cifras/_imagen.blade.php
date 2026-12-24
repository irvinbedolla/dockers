{{--
    La imagen de /estadisticas/cifras (1080 px de ancho): la misma que se ve
    en pantalla y que html2canvas-pro convierte a PNG. Espera los datos de
    App\Support\CifrasMedida::armar.
--}}
@php
    use App\Support\CifrasMedida as CM;
    $img = fn ($f) => asset('assets/images/reconocimiento/'.$f);
    $n = count($metricas);
@endphp
<style>
    .cf-img, .cf-img * { box-sizing: border-box; }
    .cf-img { width: 1080px; background: #fff; font-family: Poppins, Arial, sans-serif; color: #2E3C3D; position: relative; overflow: hidden; }
    .cf-img__fondo { position: absolute; left: 50%; top: 40px; width: 760px; margin-left: -380px; opacity: .55; }
    .cf-img > * { position: relative; }
    .cf-img > .cf-img__fondo { position: absolute; }
    .cf-img__cab { display: flex; align-items: center; gap: 16px; padding: 34px 56px 0; }
    .cf-img__cab img { height: 74px; }
    .cf-img__cab span { font-size: 17px; line-height: 1.25; font-weight: 600; color: #4A6163; }
    .cf-img__linea { display: flex; align-items: center; gap: 18px; margin: 34px 120px 0; }
    .cf-img__linea::before, .cf-img__linea::after { content: ''; flex: 1; height: 2px; background: #D5DEDE; }
    .cf-img__pill { padding: 8px 22px; border-radius: 999px; background: #EEF2F2; border: 1px solid #DDE4E4; font-size: 19px; font-weight: 600; color: #3E4C4D; white-space: nowrap; }
    .cf-img__titulo { text-align: center; font-size: 40px; font-weight: 700; color: #4A6163; margin-top: 18px; line-height: 1.15; padding: 0 40px; }
    .cf-img__sede { text-align: center; font-size: 19px; color: #6B7A7B; margin-top: 6px; }
    .cf-img__tarjetas { display: flex; flex-wrap: wrap; gap: 26px; padding: 36px 56px 44px; }
    .cf-img__t { width: 471px; background: #fff; border: 1px solid #E3E8E8; border-radius: 16px; box-shadow: 0 6px 18px rgba(46, 60, 61, .08); padding: 28px 26px; display: flex; align-items: center; gap: 22px; }
    .cf-img__t.is-ancha { width: 968px; }
    .cf-img__ico { width: 76px; height: 76px; border-radius: 50%; background: #F1F4F4; display: flex; align-items: center; justify-content: center; flex: none; }
    .cf-img__ico img { width: 34px; height: 34px; }
    .cf-img__num { font-size: 46px; font-weight: 700; color: #C9A33F; line-height: 1.05; letter-spacing: -.5px; }
    .cf-img__num.is-largo { font-size: 36px; }
    .cf-img__num.is-xlargo { font-size: 30px; }
    .cf-img__etq { margin-top: 6px; font-size: 16px; font-weight: 700; color: #4A5658; text-transform: uppercase; letter-spacing: .02em; }
    .cf-img__pie { height: 92px; background: #4A5E60; border-top: 4px solid #CEA845; display: flex; align-items: center; justify-content: center; gap: 46px; }
    .cf-img__pie .ccl { display: flex; align-items: center; gap: 8px; color: #fff; font-size: 11px; line-height: 1.15; font-weight: 600; }
    .cf-img__pie .ccl img { height: 56px; }
    .cf-img__pie .ccl b { font-size: 14px; display: block; }
    .cf-img__nota { text-align: center; font-size: 14px; color: #8A9899; padding: 0 56px 18px; margin-top: -22px; }
</style>
<div class="cf-img" id="cfImagen">
    <img class="cf-img__fondo" src="{{ $img('fondo-escudo.png') }}" alt="">
    <div class="cf-img__cab">
        <img src="{{ asset('assets/images/logo-ccl.png') }}" alt="">
        <span>Centro de Conciliación Laboral<br>del Estado de Michoacán</span>
    </div>
    <div class="cf-img__linea"><span class="cf-img__pill">{{ $periodo }}</span></div>
    <div class="cf-img__titulo">{{ $titulo }}</div>
    <div class="cf-img__sede">{{ $sedeTexto }}</div>
    <div class="cf-img__tarjetas">
        @foreach ($metricas as $i => $k)
            @php
                $valor = CM::formato($total[$k], $k);
                $largo = mb_strlen($valor);
                $ancha = $n === 1 || ($n % 2 === 1 && $i === $n - 1);
            @endphp
            <div class="cf-img__t {{ $ancha ? 'is-ancha' : '' }}">
                <div class="cf-img__ico"><img src="{{ CM::icono($k) }}" alt=""></div>
                <div>
                    <div class="cf-img__num {{ ! $ancha && $largo > 14 ? 'is-xlargo' : (! $ancha && $largo > 10 ? 'is-largo' : '') }}">{{ $valor }}</div>
                    <div class="cf-img__etq">{{ CM::METRICAS[$k][0] }}</div>
                </div>
            </div>
        @endforeach
    </div>
    <div class="cf-img__nota">Fuente: SICONCILIO{{ collect($partes)->contains(fn ($p) => str_contains($p['fuente'], 'Histórico')) ? ' e histórico del Centro' : '' }} · datos al {{ \Illuminate\Support\Carbon::parse($f['hasta'])->min(now())->format('d/m/Y') }}</div>
    <div class="cf-img__pie">
        <div class="ccl"><img src="{{ $img('ccl-blanco.png') }}" alt=""><span><b>CENTRO DE</b><b>CONCILIACIÓN</b>LABORAL DE MICHOACÁN</span></div>
        <img src="{{ $img('siconcilio-blanco.png') }}" alt="" style="height: 44px;">
        <img src="{{ $img('michoacan-blanco.png') }}" alt="" style="height: 52px;">
    </div>
</div>
