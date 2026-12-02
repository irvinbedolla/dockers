{{-- Celda "DELEGACIÓN / DEPARTAMENTO" de los listados en PDF: la delegación y, abajo, el departamento. $bien: dispositivo o consumible. --}}
<td>
    {{ mb_strtoupper($bien->delegacion ?? '') }}
    @if ($bien->departamento)<br><span class="chico">{{ mb_strtoupper($bien->departamento) }}</span>@endif
</td>
