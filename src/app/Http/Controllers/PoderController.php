<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Poder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Arr;
use App\Models\Municipios;
use App\Models\Estados;
use App\Models\User;
use App\Models\HistorialAbogado;
use Spatie\Permission\Models\Role;
use Carbon\Carbon;
//Para sacar el Id del usuario
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use App\Support\DocumentosPoder;


class PoderController extends Controller
{
    // Desde cuántos usos (ratificaciones + solicitudes + audiencias) un poder entra a "Más usados".
    public const USOS_FRECUENTES = 3;

    // Inicio de Poderes: a dónde ir (nuevo, vigentes, sin vigencia).
    public function index()
    {
        $hoy = Carbon::now()->toDateString();

        $cifras = [
            'vigentes'     => $this->filtrarVigencia(Poder::query(), 'vigentes', $hoy)->count(),
            'sin-vigencia' => $this->filtrarVigencia(Poder::query(), 'sin-vigencia', $hoy)->count(),
        ];

        return view('poderes.index', compact('cifras'));
    }

    // Poderes vigentes o sin vigencia, con apartados por estatus (Pendiente / Validado) y búsqueda.
    public function listado(Request $request, string $vigencia)
    {
        $hoy = Carbon::now()->toDateString();
        // Cada poder trae cuántas veces se ha usado (ver usosPorPoder).
        $query = $this->filtrarVigencia(Poder::query(), $vigencia, $hoy)
            ->select('abogados.*')
            ->leftJoinSub($this->usosPorPoder(), 'uso', 'uso.poder', '=', 'abogados.idAbogado')
            ->selectRaw('COALESCE(uso.usos, 0) as usos, COALESCE(uso.ratificaciones, 0) as usos_ratificaciones, COALESCE(uso.solicitudes, 0) as usos_solicitudes, COALESCE(uso.audiencias, 0) as usos_audiencias');

        $buscar = trim((string) $request->input('buscar'));
        if ($buscar !== '') {
            $query->where(function ($q) use ($buscar) {
                $q->where('idAbogado', $buscar)
                    ->orWhere(DB::raw("CONVERT(CONCAT_WS(' ', nombres_patronal, primer_apellido_patronal, segundo_apellido_patronal) USING utf8mb4)"), 'LIKE', "%{$buscar}%")
                    ->orWhere(DB::raw("CONVERT(CONCAT_WS(' ', nombre_representante, primer_apellido_representante, segundo_apellido_representante) USING utf8mb4)"), 'LIKE', "%{$buscar}%");
            });
        }

        // Conteo por estatus con la vigencia y la búsqueda ya aplicadas, sin el filtro de estatus.
        $porEstatus = (clone $query)->toBase()
            ->select('estatus')->selectRaw('COUNT(*) as total')
            ->groupBy('estatus')
            ->pluck('total', 'estatus');
        $conteo = [
            'Pendiente'  => (int) ($porEstatus['Pendiente'] ?? 0),
            'Validado'   => (int) ($porEstatus['Validado'] ?? 0),
            'mas-usados' => (clone $query)->where('uso.usos', '>=', self::USOS_FRECUENTES)->count(),
        ];

        $estatus = array_key_exists($request->input('estatus'), $conteo) ? $request->input('estatus') : null;
        if ($estatus === 'mas-usados') {
            // Los que más se usan primero.
            $query->where('uso.usos', '>=', self::USOS_FRECUENTES)->orderByDesc('uso.usos');
        } elseif ($estatus) {
            $query->where('estatus', $estatus);
        }

        $poderes = $query->orderBy('idAbogado', 'desc')
            ->paginate(25)
            ->appends($request->only(['buscar', 'estatus']));

        $poderes->through(function ($poder) {
            $poder->nombre_patronal_combinado = trim(($poder->nombres_patronal ?? '') . ' ' . ($poder->primer_apellido_patronal ?? '') . ' ' . ($poder->segundo_apellido_patronal ?? '')) ?: 'Sin nombre';
            $poder->nombre_representante_combinado = trim(($poder->nombre_representante ?? '') . ' ' . ($poder->primer_apellido_representante ?? '') . ' ' . ($poder->segundo_apellido_representante ?? '')) ?: 'Sin representante';
            $poder->url_ine = $this->urlDocumentoPoder($poder, $poder->ineDocumento);
            $poder->url_anexo = $this->urlDocumentoPoder($poder, $poder->anexo_documeto);
            $poder->url_representacion = $this->urlDocumentoPoder($poder, $poder->representacionDocumento);
            $poder->url_cartapoder = $this->urlDocumentoPoder($poder, $poder->cedulaDocumento);
            $poder->url_registro = $poder->estatus === 'Validado' ? route('PDFregistroAbogado', $poder->idAbogado) : '';
            return $poder;
        });

        $usosFrecuentes = self::USOS_FRECUENTES;

        return view('poderes.listado', compact('poderes', 'vigencia', 'conteo', 'estatus', 'usosFrecuentes'));
    }

    /**
     * Cuántas veces se ha usado cada poder: ratificaciones (turnos), solicitudes
     * (seer_solicitante cuando el poder es del solicitante, seer_citados cuando
     * representa al patrón citado) y audiencias donde compareció. Un renglón
     * por poder. Con los índices de 2026_12_02_110000 sale de los índices, sin
     * leer los renglones.
     */
    private function usosPorPoder()
    {
        // El citado puede tener un renglón por audiencia: una vez por solicitud.
        $citados = DB::table('seer_citados')->select('id_abogado', 'id_solicitud')->distinct()->whereNotNull('id_abogado');

        $usos = DB::table('turnos')->selectRaw("idAbogado as poder, 'r' as tipo")->whereNotNull('idAbogado')
            ->unionAll(DB::table('seer_solicitante')->selectRaw("poder_id as poder, 's' as tipo")->whereNotNull('poder_id'))
            ->unionAll(DB::query()->fromSub($citados, 'c')->selectRaw("id_abogado as poder, 's' as tipo"))
            ->unionAll(DB::table('audiencias')->selectRaw("poder_id as poder, 'a' as tipo")->whereNotNull('poder_id'));

        return DB::query()->fromSub($usos, 'u')
            ->select('poder')
            ->selectRaw("COUNT(*) as usos, SUM(CASE WHEN tipo = 'r' THEN 1 ELSE 0 END) as ratificaciones, SUM(CASE WHEN tipo = 's' THEN 1 ELSE 0 END) as solicitudes, SUM(CASE WHEN tipo = 'a' THEN 1 ELSE 0 END) as audiencias")
            ->groupBy('poder');
    }

    // Sin fecha de vigencia cuenta como vigente; el día de hoy todavía también.
    private function filtrarVigencia($query, string $vigencia, string $hoy)
    {
        if ($vigencia === 'sin-vigencia') {
            return $query->where('fechaVigencia', '<', $hoy);
        }

        return $query->where(function ($q) use ($hoy) {
            $q->whereNull('fechaVigencia')->orWhere('fechaVigencia', '>=', $hoy);
        });
    }

    public function buscar_poderes_ajax(Request $request)
    {
        try {
            $buscar = $request->input('search.value'); // Captura el texto escrito en el buscador
            $start = $request->input('start', 0);
            $length = $request->input('length', 10);
            $hoy = \Carbon\Carbon::now()->toDateString();
            $userRole = auth()->user()->roles->pluck('name')->all();

            // 1. Consulta base limpia
            $query = Poder::query();
            $totalRegistros = $query->count();

            // 2. BUSCADOR GLOBAL AVANZADO (Folio, Patronal o Representante)
            if (!empty($buscar)) {
                $query->where(function($q) use ($buscar) {
                    // Búsqueda directa por Folio Exacto o aproximado
                    $q->where('idAbogado', 'LIKE', "%{$buscar}%")
                    
                    // Búsqueda en la Razón Social / Parte Patronal
                    ->orWhere('nombres_patronal', 'LIKE', "%{$buscar}%")
                    ->orWhere('primer_apellido_patronal', 'LIKE', "%{$buscar}%")
                    ->orWhere('segundo_apellido_patronal', 'LIKE', "%{$buscar}%")
                    ->orWhere('rfc_patronal', 'LIKE', "%{$buscar}%")
                    
                    // Búsqueda en el Abogado / Representante Legal
                    ->orWhere('nombre_representante', 'LIKE', "%{$buscar}%")
                    ->orWhere('primer_apellido_representante', 'LIKE', "%{$buscar}%")
                    ->orWhere('segundo_apellido_representante', 'LIKE', "%{$buscar}%");
                });
            }

            // Conteo exacto después de aplicar los filtros del buscador
            $registrosFiltrados = $query->count();
            
            // Paginación segmentada desde la Base de Datos
            $poderes = $query->offset(intval($start))->limit(intval($length))->get();

            $data = [];
            foreach ($poderes as $poder) {
                // Procesamos filas usando la lógica de Badges y Modal Unificado
                $this->procesarColumnasPoder($poder, $hoy, $userRole);

                $data[] = [
                    $poder->idAbogado,
                    $poder->nombre_patronal_combinado,
                    $poder->rfc_patronal ?? 'N/A',
                    $poder->nombre_representante_combinado,
                    $poder->estatus_badge,
                    $poder->documentos_modal_btn,
                    $poder->acciones_html . $poder->agregar_rep_html,
                    $poder->eliminar_html
                ];
            }

            return response()->json([
                "draw" => intval($request->input('draw')),
                "recordsTotal" => intval($totalRegistros),
                "recordsFiltered" => intval($registrosFiltrados),
                "data" => $data
            ]);

        } catch (\Exception $e) {
            return response()->json(["error" => $e->getMessage(), "data" => []], 500);
        }
    }

    // URL firmada de un documento del poder; 'S/A' para los marcadores que no son archivo y '' si está vacío.
    private function urlDocumentoPoder($poder, $archivo)
    {
        if (empty($archivo)) {
            return '';
        }
        if (in_array($archivo, ['Sin anexo', 'Sin documento', 'Sin carta poder'], true)) {
            return 'S/A';
        }
        return signedDocRoute('documentos.ver', ['tipo' => 'poder', 'id' => $poder->idAbogado, 'archivo' => $archivo]);
    }

    private function procesarColumnasPoder($poder, $hoy, $userRole)
    {
        $poder->nombre_patronal_combinado = trim(($poder->nombres_patronal ?? '') . ' ' . ($poder->primer_apellido_patronal ?? '') . ' ' . ($poder->segundo_apellido_patronal ?? '')) ?: 'Sin nombre';
        $poder->nombre_representante_combinado = trim(($poder->nombre_representante ?? '') . ' ' . ($poder->primer_apellido_representante ?? '') . ' ' . ($poder->segundo_apellido_representante ?? '')) ?: 'Sin representante';

        // 1. Estatus Completo con Badge de vigencia
        $isVencido = (!is_null($poder->fechaVigencia) && $poder->fechaVigencia < $hoy);
        if ($isVencido) {
            $poder->estatus_badge = '<div>' . $poder->estatus . '</div><span class="badge bg-danger">Sin vigencia</span>';
        } else {
            $poder->estatus_badge = '<div>' . $poder->estatus . '</div><span class="badge bg-success">Vigente</span>';
        }

        // 2. Botón único que abre el Modal de Expediente Digital
        $poder->documentos_modal_btn = '<button type="button" class="btn btn-sm btn-info btn-ver-expediente"
            data-bs-toggle="modal"
            data-bs-target="#modalExpedienteDigital"
            data-abogado="' . $poder->nombre_representante_combinado . '"
            data-ine="' . $this->urlDocumentoPoder($poder, $poder->ineDocumento) . '"
            data-anexo="' . $this->urlDocumentoPoder($poder, $poder->anexo_documeto) . '"
            data-representacion="' . $this->urlDocumentoPoder($poder, $poder->representacionDocumento) . '"
            data-cartapoder="' . $this->urlDocumentoPoder($poder, $poder->cedulaDocumento) . '"
            data-registro="' . ($poder->estatus === "Validado" ? route('PDFregistroAbogado', $poder->idAbogado) : '') . '">
            <i class="bi bi-folder2-open"></i> Ver Expediente
        </button>';

        // Comprobamos si el usuario es Super Usuario
        $esSuperUsuario = (isset($userRole[0]) && $userRole[0] === "Super Usuario");

        // 3. Acciones de Edición e Historial (Historial protegido para Super Usuario)
        $poder->acciones_html = '';
        if (auth()->user()->can('editar-abogado')) {
            $poder->acciones_html .= '<div class="d-flex flex-column gap-1">';
            $poder->acciones_html .= '<a class="btn btn-sm btn-warning" href="' . route('poderes.edit', $poder->idAbogado) . '" onclick="editar_poder();"><i class="bi bi-pencil"></i> Editar</a>';
            
            // RESTRICCIÓN: Solo el Super Usuario ve el botón de Historial
            if ($esSuperUsuario) {
                $poder->acciones_html .= '<a class="btn btn-sm btn-secondary" href="' . route('poderes.history', $poder->idAbogado) . '"><i class="bi bi-clock-history"></i> Historial</a>';
            }
            
            $poder->acciones_html .= '</div>';
        }

        // 4. Botón Agregar Representante (Abierto para los que editan)
        $poder->agregar_rep_html = '<a href="#" class="btn btn-sm btn-success" data-bs-toggle="modal" data-bs-target="#exampleModal1" data-id="' . $poder->idAbogado . '" data-tipo="' . $poder->tipo . '"><i class="bi bi-person-plus"></i> Agregar</a>';

        // 5. Botón Eliminar (Restringido a Super Usuario + Cambio a Texto "Borrar" + Clase para Alerta)
        $poder->eliminar_html = '';
        if (auth()->user()->can('borrar-abogado') && $esSuperUsuario) {
            $poder->eliminar_html = '<form method="POST" action="' . route('poderes.destroy', $poder->idAbogado) . '" class="form-eliminar-poder">
                ' . csrf_field() . '
                <input type="hidden" name="_method" value="DELETE">
                <button class="btn btn-sm btn-danger" type="submit">Borrar</button>
            </form>';
        }
    }

    public function create()
    {
        $id_usuario = Auth::id();
        $estados = Estados::all();
        $municipios = Municipios::all();
        return view('poderes.crear', compact('id_usuario','municipios','estados'));
    }

    public function registro()
    {
        $estados = Estados::all();
        $municipios = Municipios::all();
        return view('poder', compact('municipios','estados'));
    }

    public function store(Request $request)
    {
        $data = $request->all();
        if(!isset($data['moreliaSucursal'])){
            $regionmorelia = "No";
        }
        else{
            $regionmorelia = $data['moreliaSucursal'];
        }
        if(!isset($data['uruapanSucursal'])){
            $regionuruapan = "No";
        }
        else{
            $regionuruapan = $data['uruapanSucursal'];
        }
        if(!isset($data['zamoraSucursal'])){
            $regionzamora = "No";
        }
        else{
            $regionzamora = $data['zamoraSucursal'];
        }

        //Validar documentacion
        request()->validate([
            'tipo'                      => 'required',
            'documentoPoder'            => 'nullable',
            'documentoAnexo'            => 'nullable',
        ], $data);


        if($data["tipo"] != "FisicaD"){
            //Validar las regiones
            if($regionmorelia == "No" && $regionuruapan == "No" && $regionzamora == "No"){
                return back()->withErrors('Debes seleccionar al menos una Región.');
            }
        }

        //Validar que no exista el abogado
        $abogado = Poder::where(['nombres' => $data["nombresAbogadoAlta"], 'primer_apellido' => $data["primer_apellido"], 
        'segundo_apellido' => $data["segundo_apellido"], 'empresa' => $data["empresaAbogadoAlta"]])->first();
        if(!$abogado){
            //Vamos insetar los datos para la persona fisica con representante legal
            if($data["tipo"] == "FisicaR"){
                $data_insertar = array(
                    'nombres'               => $data["nombresAbogadoAlta"],
                    'primer_apellido'       => $data["primer_apellido"],
                    'segundo_apellido'      => $data["segundo_apellido"],
                    'telefono'              => $data["telefonoAbogadoAlta"], 
                    'email'                 => $data["correoAbogadoAlta"],
                    'fechaRegistro'         => date('y-m-d'),
                    'fechaVigencia'         => $data["fechaVigenciaAlta"],
                    'empresa'               => $data["empresaAbogadoAlta"],
                    'eliminado'             => 0,
                    'curp'                  => $data["curpAbogadoAlta"],
                    'estado_poder'          => $data["estado_poder"],
                    'municipio_poder'       => $data["municipio_poder"],
                    'vialidadPoder'         => $data["vialidadPoder"],
                    'vialidad_callePoder'   => $data["vialidad_callePoder"],
                    'coloniaAbogadoAlta'    => $data["coloniaAbogadoAlta"],
                    'NExtAbogadoAlta'       => $data["NExtAbogadoAlta"],
                    'NIntAbogadoAlta'       => $data["NIntAbogadoAlta"],
                    'cpAbogadoAlta'         => $data["cpAbogadoAlta"],
                    'rfc'                   => $data["RFCAbogadoAlta"],
                    'industria'             => $data["industriaAlta"],
                    'poder'                 => $data["descripcionpoderAlta"],
                    'regionMorelia'         => $regionmorelia,
                    'regionUruapan'         => $regionuruapan,
                    'regionZamora'          => $regionuruapan,
                    'estatus'               => "Pendiente",
                    'tipo'                  => "FisicaR"
                );
            }
            else if($data["tipo"] == "Moral"){
                $data_insertar = array(
                    'nombres'               => $data["razon"],
                    'primer_apellido'       => "",
                    'segundo_apellido'      => "",
                    'telefono'              => $data["telefono_moral"], 
                    'email'                 => $data["correo_moral"],
                    'fechaRegistro'         => date('y-m-d'),
                    'fechaVigencia'         => $data["fechaVigenciaAlta"],
                    'empresa'               => $data["empresaAbogadoAlta"],
                    'eliminado'             => 0,
                    'curp'                  => $data["curp_moral"],
                    'estado_poder'          => $data["estado_poder"],
                    'municipio_poder'       => $data["municipio_poder"],
                    'vialidadPoder'         => $data["vialidadPoder"],
                    'vialidad_callePoder'   => $data["vialidad_callePoder"],
                    'coloniaAbogadoAlta'    => $data["coloniaAbogadoAlta"],
                    'NExtAbogadoAlta'       => $data["NExtAbogadoAlta"],
                    'NIntAbogadoAlta'       => $data["NIntAbogadoAlta"],
                    'cpAbogadoAlta'         => $data["cpAbogadoAlta"],
                    'rfc'                   => $data["RFCAbogadoAlta"],
                    'industria'             => $data["industriaAlta"],
                    'poder'                 => $data["descripcionpoderAlta"],
                    'regionMorelia'         => $regionmorelia,
                    'regionUruapan'         => $regionuruapan,
                    'regionZamora'          => $regionuruapan,
                    'estatus'               => "Pendiente",
                    'tipo'                  => "Moral"
                );
            }
            else if($data["tipo"] == "FisicaD"){
                $data_insertar = array(
                    'nombres'               => $data["nombre_derecho"],
                    'primer_apellido'       => $data["primero_derecho"],
                    'segundo_apellido'      => $data["segundo_derecho"],
                    'telefono'              => $data["telefono_derecho"], 
                    'email'                 => $data["correo_derecho"],
                    'fechaRegistro'         => date('y-m-d'),
                    'fechaVigencia'         => date('y-m-d'),
                    'empresa'               => $data["nombre_derecho"],
                    'eliminado'             => 0,
                    'curp'                  => $data["curp_derecha"],
                    'estado_poder'          => 16,
                    'municipio_poder'       => 16,
                    'vialidadPoder'         => "Calle",
                    'vialidad_callePoder'   => $data["vialidad_derecho"],
                    'coloniaAbogadoAlta'    => $data["colonia_derecho"],
                    'NExtAbogadoAlta'       => $data["num_ext_derecho"],
                    'NIntAbogadoAlta'       => $data["num_int_derecho"],
                    'cpAbogadoAlta'         => $data["cp_derecho"],
                    'rfc'                   => $data["RFC_derecho"],
                    'industria'             => $data["giro_derecho"],
                    'poder'                 => "",
                    'regionMorelia'         => "Si",
                    'regionUruapan'         => "Si",
                    'regionZamora'          => "Si",
                    'estatus'               => "Pendiente",
                    'tipo'                  => "FisicaD"
                );
            }

            

            // Placeholders: aún no sabemos el idAbogado (se necesita para nombrar/guardar los archivos).
            $data_insertar["ine"] = 'PENDIENTE';
            $data_insertar["cedula"] = 'Sin carta poder';
            $data_insertar["anexo"] = 'Sin anexo';
            $data_insertar["representacion"] = 'PENDIENTE';

            // Creamos primero el registro para conocer idAbogado y poder crear la carpeta con ese nombre.
            $nuevoAbogado = Poder::create($data_insertar);
            $idAbogado = $nuevoAbogado->idAbogado;
            $carpetaAbogado = 'documentos_abogados/' . $idAbogado;

            $nombre_ine = $data["nombresAbogadoAlta"]."".$data["primer_apellido"]."".$data["segundo_apellido"]."-".$data["empresaAbogadoAlta"]."_IDENTIFICACION.pdf";
            Storage::disk('s3')->putFileAs(
                $carpetaAbogado, $request->file('documentoIne'), $nombre_ine
            );

            $nombre_representación = $data["nombresAbogadoAlta"]."".$data["primer_apellido"]."".$data["segundo_apellido"]."-".$data["empresaAbogadoAlta"]."_REPRESENTACION.pdf";
            Storage::disk('s3')->putFileAs(
                $carpetaAbogado, $request->file('documentoRepresentacion'), $nombre_representación
            );

            //Si no existe
            if(!isset($data["documentoAnexo"])){
                $nombre_anexo = "Sin anexo";
            }
            else{
                $nombre_anexo = $data["nombresAbogadoAlta"]."".$data["primer_apellido"]."".$data["segundo_apellido"]."-".$data["empresaAbogadoAlta"]."_ANEXO.pdf";
                Storage::disk('s3')->putFileAs(
                    $carpetaAbogado, $request->file('documentoAnexo'), $nombre_anexo
                );
            }

            if(!isset($data["documentoPoder"])){
                $nombre_poder = "Sin carta poder";
            }
            else{
                $nombre_poder = $data["nombresAbogadoAlta"]."".$data["primer_apellido"]."".$data["segundo_apellido"]."-".$data["empresaAbogadoAlta"]."_PODER.pdf";
                Storage::disk('s3')->putFileAs(
                    $carpetaAbogado, $request->file('documentoPoder'), $nombre_poder
                );
            }

            $nuevoAbogado->ine = $nombre_ine;
            $nuevoAbogado->cedula = $nombre_poder;
            $nuevoAbogado->anexo = $nombre_anexo;
            $nuevoAbogado->representacion = $nombre_representación;
            $nuevoAbogado->save();

            return redirect()->route('poderes');
        }
        else{
            return back()->withErrors('El poder ya tiene asignado ese abogado.');
        }
    }

    public function show(Request $request)
    {
        $data = $request->all();
        
        if(!isset($data['moreliaSucursal'])){
            $regionmorelia = "No";
        }
        else{
            $regionmorelia = $data['moreliaSucursal'];
        }
        if(!isset($data['uruapanSucursal'])){
            $regionuruapan = "No";
        }
        else{
            $regionuruapan = $data['uruapanSucursal'];
        }
        if(!isset($data['zamoraSucursal'])){
            $regionzamora = "No";
        }
        else{
            $regionzamora = $data['zamoraSucursal'];
        }

        //Validar documentacion
        request()->validate([
            'nombresAbogadoAlta'        => 'required',
            'apellidosAbogadoAlta'      => 'required',
            'telefonoAbogadoAlta'       => 'required|digits:10',
            'correoAbogadoAlta'         => 'required',
            'empresaAbogadoAlta'        => 'required',
            'curpAbogadoAlta'           => 'required',
            'estado_poder'              => 'required',
            'municipio_poder'           => 'required',
            'vialidadPoder'             => 'required',
            'vialidad_callePoder'       => 'required',
            'coloniaAbogadoAlta'        => 'required',
            'NExtAbogadoAlta'           => 'required',
            'cpAbogadoAlta'             => 'required',
            'fechaVigenciaAlta'         => 'required',
            'industriaAlta'             => 'required',
            'descripcionpoderAlta'      => 'required',
            'documentoIne'              => 'required',
            'documentoRepresentacion'   => 'required',
            'documentoPoder'            => 'nullable',
            'documentoAnexo'            => 'nullable',
        ], $data);

        //Validar las regiones
        if($regionmorelia == "No" && $regionuruapan == "No" && $regionzamora == "No"){
            return back()->withErrors('Debes seleccionar al menos una Región.');
        }

        //Validar que no exista el abogado
        $abogado = Poder::where(['nombres' => $data["nombresAbogadoAlta"], 'apellidos' => $data["apellidosAbogadoAlta"], 'empresa' => $data["empresaAbogadoAlta"]])->first();
        //User::where('username','like','%John%') -> first();
        if(!$abogado){
            if(!$request->file('documentoAnexo')){
                $Anexo = "Sin anexo";
            }
            else{
                $Anexo = $request->file('documentoAnexo')->getClientOriginalName();
            }
            if(!$request->file('documentoPoder')){
                $Poder = "Sin carta poder";
            }
            else{
                $Poder = $request->file('documentoPoder')->getClientOriginalName();
            }
            

            $data_insertar= array(
                'nombres'       => $data["nombresAbogadoAlta"],
                'apellidos'     => $data["apellidosAbogadoAlta"],
                'telefono'      => $data["telefonoAbogadoAlta"],
                'email'         => $data["correoAbogadoAlta"],
                // Placeholders: aún no sabemos el idAbogado (se necesita para nombrar/guardar los archivos).
                'ine'           => 'PENDIENTE',
                'cedula'        => 'Sin carta poder',
                'anexo'         => 'Sin anexo',
                'representacion'=> 'PENDIENTE',
                'fechaRegistro' => date('y-m-d'),
                'fechaVigencia' => $data["fechaVigenciaAlta"],
                'empresa'       => $data["empresaAbogadoAlta"],
                'eliminado'     => 0,
                'curp'          => $data["curpAbogadoAlta"],
                'estado_poder'          => $data["estado_poder"],
                'municipio_poder'       => $data["municipio_poder"],
                'vialidadPoder'         => $data["vialidadPoder"],
                'vialidad_callePoder'   => $data["vialidad_callePoder"],
                'coloniaAbogadoAlta'    => $data["coloniaAbogadoAlta"],
                'NExtAbogadoAlta'       => $data["NExtAbogadoAlta"],
                'NIntAbogadoAlta'       => $data["NIntAbogadoAlta"],
                'cpAbogadoAlta'         => $data["cpAbogadoAlta"],
                'rfc'           => $data["RFCAbogadoAlta"],
                'industria'     => $data["industriaAlta"],
                'poder'         => $data["descripcionpoderAlta"],
                'regionMorelia' => $regionmorelia,
                'regionUruapan' => $regionuruapan,
                'regionZamora'  => $regionuruapan,
                'estatus'       => "Pendiente"
            );

            // Creamos primero el registro para conocer idAbogado y poder crear la carpeta con ese nombre.
            $nuevoAbogado = Poder::create($data_insertar);
            $idAbogado = $nuevoAbogado->idAbogado;
            $carpetaAbogado = 'documentos_abogados/' . $idAbogado;

            $nombre_ine = $data["nombresAbogadoAlta"]."".$data["apellidosAbogadoAlta"]."-".$data["empresaAbogadoAlta"]."_IDENTIFICACION.pdf";
            Storage::disk('s3')->putFileAs(
                $carpetaAbogado, $request->file('documentoIne'), $nombre_ine
            );

            $nombre_representación = $data["nombresAbogadoAlta"]."".$data["apellidosAbogadoAlta"]."-".$data["empresaAbogadoAlta"]."_REPRESENTACION.pdf";
            Storage::disk('s3')->putFileAs(
                $carpetaAbogado, $request->file('documentoRepresentacion'), $nombre_representación
            );

            //Si no existe
            if(!isset($data["documentoAnexo"])){
                $nombre_anexo = "Sin anexo";
            }
            else{
                $nombre_anexo = $data["nombresAbogadoAlta"]."".$data["apellidosAbogadoAlta"]."-".$data["empresaAbogadoAlta"]."_ANEXO.pdf";
                Storage::disk('s3')->putFileAs(
                    $carpetaAbogado, $request->file('documentoAnexo'), $nombre_anexo
                );
            }

            if(!isset($data["documentoPoder"])){
                $nombre_poder = "Sin carta poder";
            }
            else{
                $nombre_poder = $data["nombresAbogadoAlta"]."".$data["apellidosAbogadoAlta"]."-".$data["empresaAbogadoAlta"]."_PODER.pdf";
                Storage::disk('s3')->putFileAs(
                    $carpetaAbogado, $request->file('documentoPoder'), $nombre_poder
                );
            }

            $nuevoAbogado->ine = $nombre_ine;
            $nuevoAbogado->cedula = $nombre_poder;
            $nuevoAbogado->anexo = $nombre_anexo;
            $nuevoAbogado->representacion = $nombre_representación;
            $nuevoAbogado->save();

            return back()->with('success', 'Poder registrado correctamente, tienes 10 dias habiles para pasar al CCL a confirmar tu documentacion.');
        }
        else{
            return back()->withErrors('El poder ya tiene asignado ese abogado.');
        }
    }

    public function edit($id)
    {
        $estados = Estados::all();
        $municipios = Municipios::all();
        $poder = Poder::find($id);
        return view('poderes.editar', compact('poder','estados','municipios'));
    }

    public function history($id){
        $historiales = HistorialAbogado::where('id_abogado', $id)->get();
        $oldest = HistorialAbogado::where('id_abogado', $id)->oldest()->first();
        foreach ($historiales as $historial){
            if($historial->created_at == $oldest->created_at){
                $historial->tipo_cambio = "Creación";
            }
            else{
                $historial->tipo_cambio = "Modificación";
            }
        }
        return view('poderes.historial', compact('historiales'));
    }

    public function historyDetail($id)
    {
        $historial = HistorialAbogado::with(['usuario', 'estadoPatronal', 'municipioPatronal'])->find($id);

        if (!$historial) {
            return response()->json(['message' => 'Historial no encontrado'], 404);
        }
        $historial->makeHidden([
            'updated_at',
            'created_at',
        ]);

        if ($historial->usuario) {
            $historial->usuario->makeHidden([
                'email',
                'email_verified_at',
                'password',
                'remember_token',
                'created_at',
                'updated_at',
            ]);
        }

        $historial->url_ine = signedDocRoute('documentos.ver', ['tipo' => 'poder', 'id' => $historial->id_abogado, 'archivo' => $historial->ineDocumento]);
        $historial->url_representacion = signedDocRoute('documentos.ver', ['tipo' => 'poder', 'id' => $historial->id_abogado, 'archivo' => $historial->representacionDocumento]);
        $historial->url_cedula = signedDocRoute('documentos.ver', ['tipo' => 'poder', 'id' => $historial->id_abogado, 'archivo' => $historial->cedulaDocumento]);
        $historial->url_anexo = signedDocRoute('documentos.ver', ['tipo' => 'poder', 'id' => $historial->id_abogado, 'archivo' => $historial->anexo_documeto]);

        return response()->json($historial);
    }

    public function update(Request $request, $id)
    {
        // 1. Unificar y limpiar la validación en un solo bloque rápido usando reglas condicionales
        $request->validate([
            'tipoPersona' => 'required|in:Fisica,Moral',
            'representate' => 'required_if:tipoPersona,Fisica|in:Si,No',
            'validacion' => 'required',
            
            // Campos comunes para Persona Física
            'nombre_pF' => 'required_if:tipoPersona,Fisica',
            'primero_PF' => 'required_if:tipoPersona,Fisica',
            'segundo_Pf' => 'required_if:tipoPersona,Fisica',
            'curp_PF' => 'required_if:tipoPersona,Fisica',
            'RFC_pF' => 'required_if:tipoPersona,Fisica',
            'sexo_pf' => 'required_if:tipoPersona,Fisica',
            'giro_pF' => 'required_if:tipoPersona,Fisica',
            'correo_pF' => 'required_if:tipoPersona,Fisica',
            'telefono_PF' => 'required_if:tipoPersona,Fisica',
            'estado_pF' => 'required_if:tipoPersona,Fisica',
            'municipio_pF' => 'required_if:tipoPersona,Fisica',
            'vialidad_pF' => 'required_if:tipoPersona,Fisica',
            'vialidad_calle_pF' => 'required_if:tipoPersona,Fisica',
            'colonia_pF' => 'required_if:tipoPersona,Fisica',
            'num_ext_pF' => 'required_if:tipoPersona,Fisica',
            'cp_pF' => 'required_if:tipoPersona,Fisica',
            
            // Representación específica Física
            'nombre_representante_pF' => 'required_if:representate,Si',
            'primer_representante_pF' => 'required_if:representate,Si',
            'segundo_representante_pF' => 'required_if:representate,Si',
            'curp_representante_pF' => 'required_if:representate,Si',
            'sexo_representante_pF' => 'required_if:representate,Si',
            'correo_representante_pF' => 'required_if:representate,Si',
            'telefono_representante_pF' => 'required_if:representate,Si',
            'tipo_documento_pF' => 'required_if:representate,Si',
            'fecha_expedicion_pF' => 'required_if:representate,Si',
            'descripcion_pF' => 'required_if:representate,Si',
            'tipo_identificacion_pFCR' => 'required_if:representate,Si',
            'num_identificacion_pFCR' => 'required_if:representate,Si',
            'tipo_identificacion_pF' => 'required_if:representate,No',
            'num_identificacion_pF' => 'required_if:representate,No',

            // Campos Persona Moral
            'razon' => 'required_if:tipoPersona,Moral',
            'rfc_moral' => 'required_if:tipoPersona,Moral',
            'giro_moral' => 'required_if:tipoPersona,Moral',
            'estado_moral' => 'required_if:tipoPersona,Moral',
            'municipio_moral' => 'required_if:tipoPersona,Moral',
            'vialidad_Moral' => 'required_if:tipoPersona,Moral',
            'vialidad_calleMoral' => 'required_if:tipoPersona,Moral',
            'colonia_moral' => 'required_if:tipoPersona,Moral',
            'num_ext_moral' => 'required_if:tipoPersona,Moral',
            'cp_moral' => 'required_if:tipoPersona,Moral',
            'nombre_representante_Moral' => 'required_if:tipoPersona,Moral',
            'primer_Moral' => 'required_if:tipoPersona,Moral',
            'segundo_Moral' => 'required_if:tipoPersona,Moral',
            'curp_moral' => 'required_if:tipoPersona,Moral',
            'sexo_Moral' => 'required_if:tipoPersona,Moral',
            'correo_Moral' => 'required_if:tipoPersona,Moral',
            'telefono_Moral' => 'required_if:tipoPersona,Moral',
            'tipo_Moral' => 'required_if:tipoPersona,Moral',
            'fecha_expedicicion_Moral' => 'required_if:tipoPersona,Moral',
            'descripcion_Moral' => 'required_if:tipoPersona,Moral',
            'tipo_identificacion_Moral' => 'required_if:tipoPersona,Moral',
            'num_identificacion_Moral' => 'required_if:tipoPersona,Moral',
        ]);

        // Al editar los documentos son opcionales, pero si suben uno se revisa (ver validarPdfs()).
        $this->validarPdfs($request, [], array_keys(self::DOCUMENTOS));
        $docs = $this->prepararDocumentos($request, $request->input('tipoPersona') === 'Moral'
            ? ['documentoIne_Moral', 'documentoRepresentacion_Moral', 'documentoPoder', 'documentoAnexo']
            : ['documentoIne_pFSR', 'documentoIne_pF', 'documentoRepresentacion_pF', 'documentoPoder_pF', 'documentoAnexo_pFSR', 'documentoAnexo_pF']);

        $data = $request->all();
        $id_usuario = auth()->user()->id;
        $poder = Poder::findOrFail($id); // Uso de findOrFail para mayor seguridad

        $data_insertar = [];
        $archivos_a_guardar = [];

        // 2. Mapeo veloz de la información estructurada en memoria RAM
        if ($data["tipoPersona"] == "Fisica") {
            $base_name = trim($data["nombre_pF"]." ".$data["primero_PF"]." ".$data["segundo_Pf"])."-FISICA";

            $data_insertar = [
                'tipo'                      => "Fisica",
                'nombres_patronal'          => $data["nombre_pF"],
                'primer_apellido_patronal'  => $data["primero_PF"],
                'segundo_apellido_patronal' => $data["segundo_Pf"],
                'curp_patronal'             => $data["curp_PF"],
                'rfc_patronal'              => $data["RFC_pF"],
                'sexo_patronal'             => $data["sexo_pf"],
                'giroComercial'             => $data["giro_pF"],
                'email_patronal'            => $data["correo_pF"],
                'telefono_patronal'         => $data["telefono_PF"],
                'estado_patronal'           => $data["estado_pF"],
                'municipio_patronal'        => $data["municipio_pF"],
                'tipo_vialidad_patronal'    => $data["vialidad_pF"],
                'vialidad_patronal'         => $data["vialidad_calle_pF"],
                'colonia_patronal'          => $data["colonia_pF"],
                'num_ext_patronal'          => $data["num_ext_pF"],
                'cp_patronal'               => $data["cp_pF"],
                'estatus'                   => $data["validacion"],
                'reprecentante'             => $data["representate"],
                'mun_int_patronal'          => $data["num_int_pF"] ?? null
            ];

            // Mapeo condicional por rol de representación
            if ($data["representate"] == "No") {
                $data_insertar['tipo_identificacion'] = $data["tipo_identificacion_pF"];
                $data_insertar['num_identificacion']  = $data["num_identificacion_pF"];

                // Sin representante, el formulario de edición manda la identificación
                // y el anexo como documentoIne_pFSR / documentoAnexo_pFSR (antes se ignoraban).
                $inputIne   = $docs->tiene('documentoIne_pFSR') ? 'documentoIne_pFSR' : 'documentoIne_pF';
                $inputAnexo = $docs->tiene('documentoAnexo_pFSR') ? 'documentoAnexo_pFSR' : 'documentoAnexo_pF';

                if ($docs->tiene($inputIne)) {
                    $archivos_a_guardar[] = ['input' => $inputIne, 'name' => $base_name."_IDENTIFICACION.pdf", 'field' => 'ineDocumento'];
                }
                if ($docs->tiene('documentoRepresentacion_pF')) {
                    $archivos_a_guardar[] = ['input' => 'documentoRepresentacion_pF', 'name' => $base_name."_REPRESENTACION.pdf", 'field' => 'representacionDocumento'];
                }
                if ($docs->tiene('documentoPoder_pF')) {
                    $archivos_a_guardar[] = ['input' => 'documentoPoder_pF', 'name' => $base_name."_PODER.pdf", 'field' => 'cedulaDocumento'];
                }
                if ($docs->tiene($inputAnexo)) {
                    $archivos_a_guardar[] = ['input' => $inputAnexo, 'name' => $base_name."_ANEXO.pdf", 'field' => 'anexo_documeto'];
                }
            } else {
                $data_insertar += [
                    'nombre_representante'           => $data["nombre_representante_pF"],
                    'primer_apellido_representante'  => $data["primer_representante_pF"],
                    'segundo_apellido_representante' => $data["segundo_representante_pF"],
                    'curp_representante'             => $data["curp_representante_pF"],
                    'sexo_representante'             => $data["sexo_representante_pF"],
                    'correo_representante'           => $data["correo_representante_pF"],
                    'numero_representante'           => $data["telefono_representante_pF"],
                    'tipo_documento_representante'  => $data["tipo_documento_pF"],
                    'fechaRegistro'                  => $data["fecha_expedicion_pF"],
                    'fechaVigencia'                  => $data["fecha_vigencia_pF"] ?? null,
                    'descipcion_poder'               => $data["descripcion_pF"],
                    'tipo_identificacion'            => $data["tipo_identificacion_pFCR"],
                    'num_identificacion'             => $data["num_identificacion_pFCR"],
                ];

                if ($docs->tiene('documentoIne_pF')) {
                    $archivos_a_guardar[] = ['input' => 'documentoIne_pF', 'name' => $base_name."_IDENTIFICACION.pdf", 'field' => 'ineDocumento'];
                }
                if ($docs->tiene('documentoRepresentacion_pF')) {
                    $archivos_a_guardar[] = ['input' => 'documentoRepresentacion_pF', 'name' => $base_name."_REPRESENTACION.pdf", 'field' => 'representacionDocumento'];
                }
                if ($docs->tiene('documentoPoder_pF')) {
                    $archivos_a_guardar[] = ['input' => 'documentoPoder_pF', 'name' => $base_name."_PODER.pdf", 'field' => 'cedulaDocumento'];
                }
                if ($docs->tiene('documentoAnexo_pF')) {
                    $archivos_a_guardar[] = ['input' => 'documentoAnexo_pF', 'name' => $base_name."_ANEXO.pdf", 'field' => 'anexo_documeto'];
                }
            }
        } 
        else if ($data["tipoPersona"] == "Moral") {
            $base_name = trim($data["razon"])."-MORAL";

            $data_insertar = [
                'tipo'                           => "Moral",
                'nombres_patronal'               => $data["razon"],
                'primer_apellido_patronal'       => "",
                'segundo_apellido_patronal'      => "",
                'rfc_patronal'                   => $data["rfc_moral"],
                'giroComercial'                  => $data["giro_moral"],
                'estado_patronal'                => $data["estado_moral"],
                'municipio_patronal'             => $data["municipio_moral"],
                'tipo_vialidad_patronal'         => $data["vialidad_Moral"],
                'vialidad_patronal'              => $data["vialidad_calleMoral"],
                'colonia_patronal'               => $data["colonia_moral"],
                'num_ext_patronal'               => $data["num_ext_moral"],
                'cp_patronal'                    => $data["cp_moral"],
                'nombre_representante'           => $data["nombre_representante_Moral"],
                'primer_apellido_representante'  => $data["primer_Moral"],
                'segundo_apellido_representante' => $data["segundo_Moral"],
                'curp_representante'             => $data["curp_moral"],
                'sexo_representante'             => $data["sexo_Moral"],
                'correo_representante'           => $data["correo_Moral"],
                'numero_representante'           => $data["telefono_Moral"],
                'tipo_documento_representante'  => $data["tipo_Moral"],
                'fechaRegistro'                  => $data["fecha_expedicicion_Moral"],
                'fechaVigencia'                  => $data["fecha_vigencia_Moral"] ?? null,
                'descipcion_poder'               => $data["descripcion_Moral"],
                'estatus'                        => $data["validacion"],
                'reprecentante'                  => "Si",
                'tipo_identificacion'            => $data["tipo_identificacion_Moral"],
                'num_identificacion'             => $data["num_identificacion_Moral"],
                'mun_int_patronal'               => $data["num_int"] ?? null
            ];

            if ($docs->tiene('documentoIne_Moral')) {
                $archivos_a_guardar[] = ['input' => 'documentoIne_Moral', 'name' => $base_name."_ACTACONSTITUTIVA.pdf", 'field' => 'ineDocumento'];
            }
            if ($docs->tiene('documentoRepresentacion_Moral')) {
                $archivos_a_guardar[] = ['input' => 'documentoRepresentacion_Moral', 'name' => $base_name."_REPRESENTACION.pdf", 'field' => 'representacionDocumento'];
            }
            if ($docs->tiene('documentoPoder')) {
                $archivos_a_guardar[] = ['input' => 'documentoPoder', 'name' => $base_name."_PODER.pdf", 'field' => 'cedulaDocumento'];
            }
            if ($docs->tiene('documentoAnexo')) {
                $archivos_a_guardar[] = ['input' => 'documentoAnexo', 'name' => $base_name."_ANEXO.pdf", 'field' => 'anexo_documeto'];
            }
        }

        // 3. Reemplazo/almacenamiento de archivos dentro de la carpeta del abogado: documentos_abogados/{idAbogado}/
        //    y con prefijo {idAbogado}_ para mantener consistencia con los registros nuevos.
        $carpetaAbogado = 'documentos_abogados/' . $poder->idAbogado;
        foreach ($archivos_a_guardar as $archivo) {
            if (!$docs->tiene($archivo['input'])) {
                continue;
            }

            // El archivo anterior NO se borra: el historial (historial_abogados)
            // sigue apuntando a él. Cada versión lleva la fecha y la hora en el
            // nombre para no encimarse con la anterior (antes se sobrescribía).
            $nombreFinal = $this->nombreArchivo($poder->idAbogado, $archivo['name']);
            $nombreFinal = substr($nombreFinal, 0, -4).'_'.now()->format('Ymd-His').'.pdf';
            // Si dos campos traen el mismo PDF, el segundo queda apuntando al archivo del primero.
            $data_insertar[$archivo['field']] = $docs->guardar($archivo['input'], $carpetaAbogado, $nombreFinal);
        }

        // 4. Bloque transaccional seguro
        DB::beginTransaction();
        try {
            // Ejecutar actualización
            $poder->update($data_insertar);

            // Combinar datos anteriores con los modificados de manera limpia en RAM
            $historialPayload = array_merge($poder->toArray(), $data_insertar);
            unset($historialPayload['idAbogado'], $historialPayload['created_at'], $historialPayload['updated_at']);
            
            $historialPayload['id_abogado'] = $poder->idAbogado; // Ajusta si la PK tiene otro nombre
            $historialPayload['id_user']    = $id_usuario;
            
            HistorialAbogado::create($historialPayload);

            DB::commit();

            // Lógica de Redirección Condicional Optimizada
            if ($request->has('from_audiencia_patronal') && $request->has('solicitud_id')) {
                $params = ['id_solicitud' => $request->input('solicitud_id')];
                if ($request->filled('audiencia_id')) {
                    $params['audiencia_id'] = $request->input('audiencia_id');
                }
                return redirect()->route('vista_previa_patronal', $params);
            }

            return redirect()->route('poderes')->with('success', 'Registro actualizado con éxito.');

        } catch (\Exception $e) {
            DB::rollBack();
            return back()->withErrors('Error al actualizar el registro: ' . $e->getMessage())->withInput();
        }
    }

    public function destroy($id)
    {
        //Borrar la documentacion
        $poder = Poder::find($id);
        /*unlink(storage_path('app/documentos_abogados/'.$poder->ine));
        unlink(storage_path('app/documentos_abogados/'.$poder->representacion));
        if($poder->anexo !== "Sin anexo"){
            unlink(storage_path('app/documentos_abogados/'.$poder->anexo));
        }
        if($poder->cedula !== "Sin anexo"){
            unlink(storage_path('app/documentos_abogados/'.$poder->cedula));
        }
        */
        // Antes de borrarlo queda la foto en el historial (accion 'baja'), con quién y cuándo.
        if ($poder) {
            $this->guardarHistorial($poder, 'baja');
            $poder->delete();
        }
        // De vuelta al listado del que se borró, con sus filtros.
        return redirect()->back();
    }

    public function publico(Request $request)
    {
        // Los documentos se revisan y se dejan listos (repetidos enlazados, los
        // pesados reducidos) antes de crear nada: ver validarPdfs() y prepararDocumentos().
        if ($request->input('tipoPersona') === 'Moral') {
            [$requeridos, $opcionales] = [['documentoIne_Moral', 'documentoRepresentacion_Moral', 'documentoPoder'], ['documentoAnexo']];
        } elseif ($request->input('representate') === 'No') {
            [$requeridos, $opcionales] = [['documentoIne_pFSR'], ['documentoAnexo_pFSR']];
        } else {
            [$requeridos, $opcionales] = [['documentoIne_pF', 'documentoRepresentacion_pF', 'documentoPoder_pF'], ['documentoAnexo_pF']];
        }
        $this->validarPdfs($request, $requeridos, $opcionales);
        $docs = $this->prepararDocumentos($request, array_merge($requeridos, $opcionales));

        $data = $request->all();
        $id_user_historial = Auth::id() ?? 0;

        //Vamos insetar los datos para la persona fisica con representante legal
        if($data["tipoPersona"] == "Fisica"){
            if($data["representate"] == "No"){
                $data_insertar = array(
                        'tipo'                      => $data["tipoPersona"],
                        'nombres_patronal'          => $data["nombre_pF"],
                        'primer_apellido_patronal'  => $data["primero_PF"],
                        'segundo_apellido_patronal' => $data["segundo_Pf"],
                        'curp_patronal'             => $data["curp_PF"],
                        'rfc_patronal'              => $data["RFC_pF"],
                        'sexo_patronal'             => $data["sexo_pf"],
                        'giroComercial'             => $data["giro_pF"],
                        'email_patronal'            => $data["correo_pF"],
                        'telefono_patronal'         => $data["telefono_PF"],
                        'estado_patronal'           => $data["estado_pF"],
                        'municipio_patronal'        => $data["municipio_pF"],
                        'tipo_vialidad_patronal'    => $data["vialidad_pF"],
                        'vialidad_patronal'         => $data["vialidad_calle_pF"],
                        'colonia_patronal'          => $data["colonia_pF"],
                        'num_ext_patronal'          => $data["num_ext_pF"],
                        'cp_patronal'               => $data["cp_pF"],
                        'estatus'                   => "Pendiente",
                        'reprecentante'             => "No",
                        'idUsuario'                     => $id_user_historial,
                        'tipo_identificacion'       => $data["tipo_identificacion_pF"],
                        'num_identificacion'        => $data["num_identificacion_pF"],
						'ineDocumento'               => 'PENDIENTE',
						'anexo_documeto'             => 'Sin anexo'
                );

                // Creamos primero el registro para conocer idAbogado y poder crear la carpeta con ese nombre.
                $nuevoAbogado = Poder::create($data_insertar);
                $idAbogado = $nuevoAbogado->idAbogado;
                $carpetaAbogado = 'documentos_abogados/' . $idAbogado;

                $nombre_ine_original = $data["nombre_pF"]." ".$data["primero_PF"]." ".$data["segundo_Pf"]."-FISICA"."_IDENTIFICACION.pdf";
                $nombre_ine = $docs->guardar('documentoIne_pFSR', $carpetaAbogado, $this->nombreArchivo($idAbogado, $nombre_ine_original));
                if(!$docs->tiene('documentoAnexo_pFSR')){
                    $nombre_anexo = "Sin anexo";
                }
                else{
                    $nombre_anexo_original = $data["nombre_pF"]." ".$data["primero_PF"]." ".$data["segundo_Pf"]."-FISICA"."_ANEXO.pdf";
                    $nombre_anexo = $docs->guardar('documentoAnexo_pFSR', $carpetaAbogado, $this->nombreArchivo($idAbogado, $nombre_anexo_original));
                }

                if(isset($data["num_int_pF"])){
                    $nuevoAbogado->mun_int_patronal = $data["num_int_pF"];
                }

                // Guardamos los nombres ya con prefijo y carpeta.
                $nuevoAbogado->ineDocumento = $nombre_ine;
                $nuevoAbogado->anexo_documeto = $nombre_anexo;
                $nuevoAbogado->save();
                
                $historialPayload = $nuevoAbogado->toArray();
                unset($historialPayload['idAbogado'], $historialPayload['created_at'], $historialPayload['updated_at']);
                $historialPayload['id_abogado'] = $nuevoAbogado->idAbogado;
                $historialPayload['id_user'] = $id_user_historial;
                HistorialAbogado::create($historialPayload);

                $mensaje = "Su registro fue guardado con éxito, tu número de folio es: ".$nuevoAbogado->idAbogado. " 
                *La validación del registro patronal quedará sujeta a la certificación de la documentación que realice la persona conciliadora, lo anterior de conformidad con lo 
                establecido en el artículo 684-I, fracción I y II, de la Ley Federal del Trabajo; por lo que se le solicita acudir a su siguiente audiencia de conciliación con la 
                Documentación original en formato físico, a fin de realizar el cotejo correspondiente.";
                    
                    
                return redirect()->route('poder-crear')->with('success', $mensaje);
            }
            else if($data["representate"] == "Si"){
                $data_insertar = array(
                        'nombres_patronal'          => $data["nombre_pF"],
                        'primer_apellido_patronal'  => $data["primero_PF"],
                        'segundo_apellido_patronal' => $data["segundo_Pf"],
                        'curp_patronal'             => $data["curp_PF"],
                        'rfc_patronal'              => $data["RFC_pF"],
                        'sexo_patronal'             => $data["sexo_pf"],
                        'giroComercial'             => $data["giro_pF"],
                        'email_patronal'            => $data["correo_pF"],
                        'telefono_patronal'         => $data["telefono_PF"],
                        'estado_patronal'           => $data["estado_pF"],
                        'municipio_patronal'        => $data["municipio_pF"],
                        'tipo_vialidad_patronal'    => $data["vialidad_pF"],
                        'vialidad_patronal'         => $data["vialidad_calle_pF"],
                        'colonia_patronal'          => $data["colonia_pF"],
                        'num_ext_patronal'          => $data["num_ext_pF"],
                        'cp_patronal'               => $data["cp_pF"],
                        'nombre_representante'          => $data["nombre_representante_pF"],
                        'primer_apellido_representante' => $data["primer_representante_pF"],
                        'segundo_apellido_representante'=> $data["segundo_representante_pF"],
                        'curp_representante'            => $data["curp_representante_pF"],
                        'sexo_representante'            => $data["sexo_representante_pF"],
                        'correo_representante'          => $data["correo_representante_pF"],
                        'numero_representante'          => $data["telefono_representante_pF"],
                        'tipo_documento_representante'  => $data["tipo_documento_pF"],
                        'fechaRegistro'                 => $data["fecha_expedicion_pF"],
                        //'fechaVigencia'                 => $data["fecha_vigencia_pF"],
                        'descipcion_poder'              => $data["descripcion_pF"],
                        // Placeholders: los nombres reales se ponen al guardar los archivos.
                        'representacionDocumento'       => 'PENDIENTE',
                        'ineDocumento'                  => 'PENDIENTE',
                        'tipo'                          => $data["tipoPersona"],
                        'estatus'                       => "Pendiente",
                        'reprecentante'                 => "Si",
                        'idUsuario'                     => $id_user_historial,
                        'tipo_identificacion'           => $data["tipo_identificacion_pFCR"],
                        'num_identificacion'            => $data["num_identificacion_pFCR"]
                );

                // Creamos primero el registro para conocer idAbogado y poder crear carpeta.
                $nuevoAbogado = Poder::create($data_insertar);
                $idAbogado = $nuevoAbogado->idAbogado;
                $carpetaAbogado = 'documentos_abogados/' . $idAbogado;

                $nombre_ine_original = $data["nombre_pF"]." ".$data["primero_PF"]." ".$data["segundo_Pf"]."-FISICA"."_IDENTIFICACION.pdf";
                $nombre_ine = $docs->guardar('documentoIne_pF', $carpetaAbogado, $this->nombreArchivo($idAbogado, $nombre_ine_original));

                $nombre_reprecentacion_original = $data["nombre_representante_pF"]." ".$data["primer_representante_pF"]." ".$data["segundo_representante_pF"]."-FISICA"."_REPRESENTACION.pdf";
                $nombre_reprecentacion = $docs->guardar('documentoRepresentacion_pF', $carpetaAbogado, $this->nombreArchivo($idAbogado, $nombre_reprecentacion_original));

                // Si es el mismo PDF que la identificación, queda apuntando a ese archivo.
                $nombre_poder_original = $data["nombre_pF"]." ".$data["primero_PF"]." ".$data["segundo_Pf"]."-FISICA"."_PODER.pdf";
                $nombre_poder = $docs->guardar('documentoPoder_pF', $carpetaAbogado, $this->nombreArchivo($idAbogado, $nombre_poder_original));

                if(!$docs->tiene('documentoAnexo_pF')){
                    $nombre_anexo = "Sin anexo";
                }
                else{
                    $nombre_anexo_original = $data["nombre_pF"]." ".$data["primero_PF"]." ".$data["segundo_Pf"]."-FISICA"."_ANEXO.pdf";
                    $nombre_anexo = $docs->guardar('documentoAnexo_pF', $carpetaAbogado, $this->nombreArchivo($idAbogado, $nombre_anexo_original));
                }

                $nuevoAbogado->ineDocumento = $nombre_ine;
                $nuevoAbogado->representacionDocumento = $nombre_reprecentacion;
                $nuevoAbogado->cedulaDocumento = $nombre_poder;
                $nuevoAbogado->anexo_documeto = $nombre_anexo;
                // Núm. interior y vigencia van al registro (antes se ponían en el
                // arreglo ya guardado y se perdían).
                if(!empty($data["num_int_pF"])){
                    $nuevoAbogado->mun_int_patronal = $data["num_int_pF"];
                }
                if(!empty($data["fecha_vigencia_pF"])){
                    $nuevoAbogado->fechaVigencia = $data["fecha_vigencia_pF"];
                }
                $nuevoAbogado->save();
                
                $historialPayload = $nuevoAbogado->toArray();
                unset($historialPayload['idAbogado'], $historialPayload['created_at'], $historialPayload['updated_at']);
                $historialPayload['id_abogado'] = $nuevoAbogado->idAbogado;
                $historialPayload['id_user'] = $id_user_historial;
                HistorialAbogado::create($historialPayload);

                $mensaje = "Su registro fue guardado con éxito, tu número de folio es: ".$nuevoAbogado->idAbogado. " 
                *La validación del registro patronal quedará sujeta a la certificación de la documentación que realice la persona conciliadora, lo anterior de conformidad con lo 
                establecido en el artículo 684-I, fracción I y II, de la Ley Federal del Trabajo; por lo que se le solicita acudir a su siguiente audiencia de conciliación con la 
                Documentación original en formato físico, a fin de realizar el cotejo correspondiente.";
                        
                return redirect()->route('poder-crear')->with('success', $mensaje);
            }   
        }
        else if($data["tipoPersona"] == "Moral"){
            $data_insertar = array(
                    'nombres_patronal'          => $data["razon"],
                    'primer_apellido_patronal'  => "",
                    'segundo_apellido_patronal' => "",
                    'rfc_patronal'              => $data["rfc_moral"],
                    'giroComercial'             => $data["giro_moral"],
                    'estado_patronal'           => $data["estado_moral"],
                    'municipio_patronal'        => $data["municipio_moral"],
                    'tipo_vialidad_patronal'    => $data["vialidad_Moral"],
                    'vialidad_patronal'         => $data["vialidad_calleMoral"],
                    'colonia_patronal'          => $data["colonia_moral"],
                    'num_ext_patronal'          => $data["num_ext_moral"],
                    'cp_patronal'               => $data["cp_moral"],
                    'nombre_representante'          => $data["nombre_representante_Moral"],
                    'primer_apellido_representante' => $data["primer_Moral"],
                    'segundo_apellido_representante'=> $data["segundo_Moral"],
                    'curp_representante'            => $data["curp_moral"],
                    'sexo_representante'            => $data["sexo_Moral"],
                    'correo_representante'          => $data["correo_Moral"],
                    'numero_representante'          => $data["telefono_Moral"],
                    'tipo_documento_representante'  => $data["tipo_Moral"],
                    'fechaRegistro'                 => $data["fecha_expedicicion_Moral"],
                    //'fechaVigencia'                 => $data["fecha_vigencia_Moral"],
                    'descipcion_poder'              => $data["descripcion_Moral"],
                    // Placeholders: los nombres reales se ponen al guardar los archivos.
                    'representacionDocumento'       => 'PENDIENTE',
                    'ineDocumento'                  => 'PENDIENTE',
                    'cedulaDocumento'               => 'PENDIENTE',
                    'tipo'                          => $data["tipoPersona"],
                    'estatus'                       => "Pendiente",
                    'reprecentante'                 => "Si",
                    'idUsuario'                     => $id_user_historial,
                    'tipo_identificacion'           => $data["tipo_identificacion_Moral"],
                    'num_identificacion'            => $data["num_identificacion_Moral"]
            );       

            // Crear primero el registro para obtener idAbogado y guardar documentos en su carpeta.
            $nuevoAbogado = Poder::create($data_insertar);
            $idAbogado = $nuevoAbogado->idAbogado;
            $carpetaAbogado = 'documentos_abogados/' . $idAbogado;

            $nombre_ine_original = $data["razon"]."-MORAL"."_ACTACONSTITUTIVA.pdf";
            $nombre_ine = $docs->guardar('documentoIne_Moral', $carpetaAbogado, $this->nombreArchivo($idAbogado, $nombre_ine_original));

            $nombre_reprecentacion_original = $data["razon"]."-MORAL"."_REPRESENTACION.pdf";
            $nombre_reprecentacion = $docs->guardar('documentoRepresentacion_Moral', $carpetaAbogado, $this->nombreArchivo($idAbogado, $nombre_reprecentacion_original));

            // Si es el mismo PDF que el acta constitutiva, queda apuntando a ese archivo.
            $nombre_poder_original = $data["razon"]."-MORAL"."_PODER.pdf";
            $nombre_poder = $docs->guardar('documentoPoder', $carpetaAbogado, $this->nombreArchivo($idAbogado, $nombre_poder_original));

            if(!$docs->tiene('documentoAnexo')){
                $nombre_anexo = "Sin anexo";
            }
            else{
                $nombre_anexo_original = $data["razon"]."-MORAL"."_ANEXO.pdf";
                $nombre_anexo = $docs->guardar('documentoAnexo', $carpetaAbogado, $this->nombreArchivo($idAbogado, $nombre_anexo_original));
            }

            $nuevoAbogado->ineDocumento = $nombre_ine;
            $nuevoAbogado->representacionDocumento = $nombre_reprecentacion;
            $nuevoAbogado->cedulaDocumento = $nombre_poder;
            $nuevoAbogado->anexo_documeto = $nombre_anexo;
            // Núm. interior y vigencia van al registro (antes se ponían en el
            // arreglo ya guardado y se perdían).
            if(!empty($data["num_int"])){
                $nuevoAbogado->mun_int_patronal = $data["num_int"];
            }
            if(!empty($data["fecha_vigencia_Moral"])){
                $nuevoAbogado->fechaVigencia = $data["fecha_vigencia_Moral"];
            }
            $nuevoAbogado->save();

            $historialPayload = $nuevoAbogado->toArray();
            unset($historialPayload['idAbogado'], $historialPayload['created_at'], $historialPayload['updated_at']);
            $historialPayload['id_abogado'] = $nuevoAbogado->idAbogado;
            $historialPayload['id_user'] = $id_user_historial;
            HistorialAbogado::create($historialPayload);

            $mensaje = "Su registro fue guardado con éxito, tu número de folio es: ".$nuevoAbogado->idAbogado. " 
            *La validación del registro patronal quedará sujeta a la certificación de la documentación que realice la persona conciliadora, lo anterior de conformidad con lo 
            establecido en el artículo 684-I, fracción I y II, de la Ley Federal del Trabajo; por lo que se le solicita acudir a su siguiente audiencia de conciliación con la 
            Documentación original en formato físico, a fin de realizar el cotejo correspondiente.";
                    
            return redirect()->route('poder-crear')->with('success', $mensaje);
        }
    }
    
     //PDF Acuse de confirmación de registro de abogados
     public function VerPDFregistroAbogado($idAbogado){
        $abogado = Poder::find($idAbogado);
        //dd($abogado);
        /*$solicitud = SeerPerGeneral::find($id);
        $solicitante  = SeerPerGeneral::join("seer_solicitante","seer_solicitante.id_solicitud","=","seer_general.id");
        $solicitante = $solicitante->where("seer_solicitante.id_solicitud", "=", $solicitud["id"])
        ->first();

        $citados = SeerCitados::where('id_solicitud', $id)->get();*/
       
        $pdf = \PDF::loadView('PDF/Abogados/acuseAbogado', compact('idAbogado','abogado'))
        ->setPaper('a4', 'portrait')
        ->setOption('isHtml5ParserEnabled', true)
        ->setOption('isPhpEnabled', true);

        $nombreArchivo = 'acuse_abogado_' . $abogado->idAbogado .'.pdf';
        return $pdf->download($idAbogado.'_'.$abogado->ineDocumento.'.pdf');

     }

     public function agregarRepresentante(Request $request)
     {
         $data = $request->all();
         $id = $data['idAbogado'];
         $poder = Poder::findOrFail($id);

         // Los documentos se revisan y se dejan listos antes de crear el nuevo
         // folio (ver validarPdfs() y prepararDocumentos()).
         $requeridos = array_merge($poder->tipo === 'Moral' ? ['documentoActa_Moral'] : [], ['documentoRepresentacion_pF', 'documentoPoder_pF']);
         $this->validarPdfs($request, $requeridos, ['documentoAnexo_pF']);
         $docs = $this->prepararDocumentos($request, array_merge($requeridos, ['documentoAnexo_pF']));
 
         $id_user_historial = Auth::id() ?? 0;
 
         $data_insertar = array(
                 'nombres_patronal'          => $poder->nombres_patronal,
                 'primer_apellido_patronal'  => $poder->primer_apellido_patronal,
                 'segundo_apellido_patronal' => $poder->segundo_apellido_patronal,
                 'curp_patronal'             => $poder->curp_patronal,
                 'rfc_patronal'              => $poder->rfc_patronal,
                 'sexo_patronal'             => $poder->sexo_patronal,
                 'giroComercial'             => $poder->giroComercial,
                 'email_patronal'            => $poder->email_patronal,
                 'telefono_patronal'         => $poder->telefono_patronal,
                 'estado_patronal'           => $poder->estado_patronal,
                 'municipio_patronal'        => $poder->municipio_patronal,
                 'tipo_vialidad_patronal'    => $poder->tipo_vialidad_patronal,
                 'vialidad_patronal'         => $poder->vialidad_patronal,
                 'colonia_patronal'          => $poder->colonia_patronal,
                 'num_ext_patronal'          => $poder->num_ext_patronal,
                 'cp_patronal'               => $poder->cp_patronal,
                 'nombre_representante'          => $data["nombre_representante_pF"],
                 'primer_apellido_representante' => $data["primer_representante_pF"],
                 'segundo_apellido_representante'=> $data["segundo_representante_pF"],
                 'curp_representante'            => $data["curp_representante_pF"],
                 'sexo_representante'            => $data["sexo_representante_pF"],
                 'correo_representante'          => $data["correo_representante_pF"],
                 'numero_representante'          => $data["telefono_representante_pF"],
                 'tipo_documento_representante'  => $data["tipo_documento_pF"],
                 'fechaRegistro'                 => $data["fecha_expedicion_pF"],
                 'descipcion_poder'              => $data["descripcion_pF"],
                 'tipo'                          => $poder->tipo,
                 'estatus'                       => "Pendiente",
                 'reprecentante'                 => "Si",
                 'tipo_identificacion'           => $data["tipo_identificacion_pFCR"],
                 'num_identificacion'            => $data["num_identificacion_pFCR"]
         );

     $data_insertar['ineDocumento'] = $poder->ineDocumento;
     $data_insertar['representacionDocumento'] = $poder->representacionDocumento;
     $data_insertar['cedulaDocumento'] = $poder->cedulaDocumento;
     $data_insertar['anexo_documeto'] = 'Sin anexo';
 
         $nuevoAbogado = Poder::create($data_insertar);
         $nuevoIdAbogado = $nuevoAbogado->idAbogado;
         $carpetaAbogado = 'documentos_abogados/' . $nuevoIdAbogado;

         if ($poder->tipo == "Moral" && $docs->tiene('documentoActa_Moral')) {
             $nombre_ine_original = $poder->nombres_patronal."-AGREGADO_ACTACONSTITUTIVA.pdf";
             $nombre_ine = $this->nombreArchivo($nuevoIdAbogado, $nombre_ine_original);
             $nombre_ine = $docs->guardar('documentoActa_Moral', $carpetaAbogado, $nombre_ine);
             $nuevoAbogado->ineDocumento = $nombre_ine;
         }

         if ($docs->tiene('documentoRepresentacion_pF')) {
             $nombre_reprecentacion_original = $data["nombre_representante_pF"]." ".$data["primer_representante_pF"]." ".$data["segundo_representante_pF"]."-AGREGADO_REPRESENTACION.pdf";
             $nombre_reprecentacion = $this->nombreArchivo($nuevoIdAbogado, $nombre_reprecentacion_original);
             $nombre_reprecentacion = $docs->guardar('documentoRepresentacion_pF', $carpetaAbogado, $nombre_reprecentacion);
             $nuevoAbogado->representacionDocumento = $nombre_reprecentacion;
         }

         if (empty($nuevoAbogado->representacionDocumento)) {
             $nuevoAbogado->representacionDocumento = $poder->representacionDocumento;
         }

         if ($docs->tiene('documentoPoder_pF')) {
             $nombre_poder_original = $poder->nombres_patronal." ".$poder->primer_apellido_patronal." ".$poder->segundo_apellido_patronal."-AGREGADO_PODER.pdf";
             $nombre_poder = $this->nombreArchivo($nuevoIdAbogado, $nombre_poder_original);
             $nombre_poder = $docs->guardar('documentoPoder_pF', $carpetaAbogado, $nombre_poder);
             $nuevoAbogado->cedulaDocumento = $nombre_poder;
         }

         if (empty($nuevoAbogado->cedulaDocumento)) {
             $nuevoAbogado->cedulaDocumento = $poder->cedulaDocumento;
         }

         if ($docs->tiene('documentoAnexo_pF')) {
             $nombre_anexo_original = $poder->nombres_patronal." ".$poder->primer_apellido_patronal." ".$poder->segundo_apellido_patronal."-AGREGADO_ANEXO.pdf";
             $nombre_anexo = $this->nombreArchivo($nuevoIdAbogado, $nombre_anexo_original);
             $nombre_anexo = $docs->guardar('documentoAnexo_pF', $carpetaAbogado, $nombre_anexo);
             $nuevoAbogado->anexo_documeto = $nombre_anexo;
         } else {
             $nuevoAbogado->anexo_documeto = "Sin anexo";
         }
 
         // Lo que no se volvió a subir se copia a la carpeta del folio nuevo:
         // antes sólo se copiaba el nombre y el archivo seguía en la carpeta
         // del folio anterior, así que el enlace no abría.
         // Si dos campos comparten un mismo archivo (acta = poder), se copia una vez.
         $copiados = [];
         foreach (['ineDocumento', 'representacionDocumento', 'cedulaDocumento'] as $campo) {
             if ($nuevoAbogado->{$campo} === $poder->{$campo}) {
                 $archivo = (string) $poder->{$campo};
                 $nuevoAbogado->{$campo} = $copiados[$archivo] ??= $this->copiarDocumento($poder, $archivo, $nuevoIdAbogado);
             }
         }

         if(isset($data["fecha_vigencia_pF"])){
             $nuevoAbogado->fechaVigencia = $data["fecha_vigencia_pF"];
         }

         $nuevoAbogado->save();
         
         $this->guardarHistorial($nuevoAbogado, 'representante', $poder->idAbogado);
 
         $mensaje = "El representante ha sido agregado exitosamente y se generó el nuevo registro patronal con el folio: " . $nuevoAbogado->idAbogado;
         return redirect()->back()->with('success', $mensaje);
     }

    /**
     * Historial de cambios resumido para el modal del listado: quién, cuándo
     * (con segundos) y qué cambió en cada movimiento (App\Support\HistorialPoderes).
     */
    public function historialResumen($id)
    {
        abort_unless(auth()->user()?->can('poderes_ver_historial'), 403);

        return response()->json(
            \App\Support\HistorialPoderes::resumen((int) $id) + ['detalle' => route('poderes.history', $id)]
        )->header('Cache-Control', 'no-store');
    }

    /**
     * Foto del poder en historial_abogados con quién y cuándo. $accion:
     * 'representante' (folio nuevo; $origen es el folio del que salió) o
     * 'baja'; null para altas y ediciones (se deducen al leer).
     */
    private function guardarHistorial(Poder $poder, ?string $accion = null, $origen = null): void
    {
        $payload = $poder->toArray();
        unset($payload['idAbogado'], $payload['created_at'], $payload['updated_at']);
        $payload['id_abogado'] = $poder->idAbogado;
        $payload['id_user']    = Auth::id() ?? 0;
        if (\App\Support\HistorialPoderes::conAccion()) {
            $payload['accion']         = $accion;
            $payload['origen_abogado'] = $origen;
        }

        HistorialAbogado::create($payload);
    }

    /**
     * Copia un documento del folio $origen a la carpeta de $nuevoId y regresa
     * el nombre nuevo. Si no lo encuentra (o es un marcador como "Sin anexo"),
     * deja el nombre como estaba.
     */
    private function copiarDocumento(Poder $origen, string $archivo, $nuevoId): string
    {
        if (in_array($archivo, ['', 'Sin anexo', 'Sin documento', 'Sin carta poder', 'PENDIENTE'], true)) {
            return $archivo;
        }

        $disco  = Storage::disk('s3');
        $fuente = collect(['documentos_abogados/'.$origen->idAbogado.'/'.$archivo, 'documentos_abogados/'.$archivo])
            ->first(fn ($ruta) => $disco->exists($ruta));
        if (! $fuente) {
            return $archivo;
        }

        $nombre = $this->nombreArchivo($nuevoId, preg_replace('/^\d+_/', '', $archivo));
        try {
            $disco->copy($fuente, 'documentos_abogados/'.$nuevoId.'/'.$nombre);
        } catch (\Throwable $e) {
            report($e);

            return $archivo;
        }

        return $nombre;
    }

    /**
     * Tamaño máximo de cada PDF al subirlo, en KB. El acta constitutiva y el
     * documento que acredita la personería suelen ser escaneos largos: se
     * aceptan hasta 150 MB y lo que pase de 20 MB se reduce antes de guardarse
     * (ver App\Support\DocumentosPoder). Los demás, hasta 10 MB.
     * PDF_GRANDE_KB debe coincidir con upload_max_filesize del pool "poderes"
     * de PHP-FPM (php-fpm-poderes.conf); los dos, con limite_archivos.js.
     */
    private const PDF_MAX_KB = 10240;

    private const PDF_GRANDE_KB = 153600;

    /** Campos que aceptan PDF grandes (PDF_GRANDE_KB). Igual en limite_archivos.js. */
    private const DOCUMENTOS_GRANDES = ['documentoIne_Moral', 'documentoActa_Moral', 'documentoPoder', 'documentoPoder_pF'];

    /** Cómo se llama cada documento en los mensajes de error. */
    private const DOCUMENTOS = [
        'documentoIne_Moral'            => 'el acta constitutiva',
        'documentoActa_Moral'           => 'el acta constitutiva',
        'documentoRepresentacion_Moral' => 'la identificación del representante legal',
        'documentoPoder'                => 'el documento que acredita la personería',
        'documentoAnexo'                => 'el anexo',
        'documentoIne_pF'               => 'la identificación del empleador',
        'documentoIne_pFSR'             => 'la identificación del empleador',
        'documentoRepresentacion_pF'    => 'la identificación del representante legal',
        'documentoPoder_pF'             => 'el documento que acredita la personería',
        'documentoAnexo_pF'             => 'el anexo',
        'documentoAnexo_pFSR'           => 'el anexo',
    ];

    /**
     * Revisa en el servidor que los documentos sean PDF dentro de su límite
     * (PDF_GRANDE_KB para DOCUMENTOS_GRANDES, PDF_MAX_KB para los demás). Antes
     * sólo lo revisaba el navegador: un archivo que PHP rechazaba por tamaño
     * llegaba vacío y el registro se guardaba sin él (Agregar representante)
     * o tronaba a medias (registro público). "uploaded" es la regla que
     * Laravel marca cuando PHP no aceptó el archivo.
     *
     * Un campo obligatorio que el navegador marcó como "el mismo archivo que
     * otro campo" no tiene que traer archivo: usa el del otro. Y un campo de
     * 10 MB que trae el mismo PDF que uno grande (la identificación que también
     * acredita la personería) tiene el límite del grande.
     */
    private function validarPdfs(Request $request, array $requeridos, array $opcionales = []): void
    {
        $campos = array_merge($requeridos, $opcionales);
        $enlazados = DocumentosPoder::enlazadosPorNavegador($request, $campos);

        $reglas = [];
        $mensajes = [];
        foreach ($campos as $campo) {
            $grande = $this->aceptaPdfGrande($request, $campo, $campos, $enlazados);
            $obligatorio = in_array($campo, $requeridos, true) && ! isset($enlazados[$campo]);
            $reglas[$campo] = [$obligatorio ? 'required' : 'nullable', 'file', 'mimes:pdf', 'max:'.($grande ? self::PDF_GRANDE_KB : self::PDF_MAX_KB)];

            $megas = $grande ? self::PDF_GRANDE_KB / 1024 : self::PDF_MAX_KB / 1024;
            $mensajes[$campo.'.uploaded'] = "No se pudo subir :attribute: pesa más de {$megas} MB o se cortó la conexión. Intenta de nuevo con un PDF más ligero.";
            $mensajes[$campo.'.max'] = ":Attribute pesa más de {$megas} MB. Escanéalo a menor resolución e intenta de nuevo.";
        }

        $request->validate($reglas, $mensajes + [
            'required' => 'Falta subir :attribute.',
            'file'     => 'No se pudo subir :attribute. Intenta de nuevo.',
            'mimes'    => ':Attribute debe ser un archivo PDF.',
        ], self::DOCUMENTOS);
    }

    /**
     * ¿El campo puede traer un PDF grande? Sí si es de DOCUMENTOS_GRANDES, o si
     * su PDF es el mismo que el de uno de ellos: porque llegó idéntico (mismo
     * tamaño y SHA-256) o porque el navegador enlazó el grande a este campo.
     */
    private function aceptaPdfGrande(Request $request, string $campo, array $campos, array $enlazados): bool
    {
        if (in_array($campo, self::DOCUMENTOS_GRANDES, true)) {
            return true;
        }
        if (! $request->hasFile($campo) || ! $request->file($campo)->isValid()
            || $request->file($campo)->getSize() <= self::PDF_MAX_KB * 1024) {
            return false;
        }

        $ruta = $request->file($campo)->getRealPath();
        foreach (array_intersect(self::DOCUMENTOS_GRANDES, $campos) as $grande) {
            if (($enlazados[$grande] ?? null) === $campo) {
                return true;
            }
            if ($request->hasFile($grande) && $request->file($grande)->isValid()
                && $request->file($grande)->getSize() === $request->file($campo)->getSize()
                && hash_file('sha256', $request->file($grande)->getRealPath()) === hash_file('sha256', $ruta)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Deja listos los PDF del envío (repetidos enlazados y los pesados ya
     * reducidos) antes de crear o tocar el registro. Ver App\Support\DocumentosPoder.
     */
    private function prepararDocumentos(Request $request, array $campos): DocumentosPoder
    {
        @set_time_limit(600);

        $campos = array_values(array_merge(
            array_intersect($campos, self::DOCUMENTOS_GRANDES),
            array_diff($campos, self::DOCUMENTOS_GRANDES),
        ));

        return DocumentosPoder::preparar($request, $campos, self::DOCUMENTOS);
    }

    /**
     * Nombre con que se guarda un documento: "{id}_{nombre}{-TIPO_DOCUMENTO.pdf}".
     * El nombre sale de la razón social o del nombre de la persona y ahí suele
     * haber "/" ("Y/O", "95/24"): en S3 eso parte el archivo en carpetas y el
     * enlace ya no abre. Se cambian por "-" esos caracteres y los que rompen
     * rutas o direcciones, y se recorta para no pasar el largo de un nombre.
     */
    private function nombreArchivo(int|string $idAbogado, string $nombre): string
    {
        $sufijo = '.pdf';
        if (preg_match('/^(.*?)(-[A-Z]+_[A-Z]+\.pdf)$/su', $nombre, $m)) {
            [$nombre, $sufijo] = [$m[1], $m[2]];
        } elseif (str_ends_with(strtolower($nombre), '.pdf')) {
            $nombre = substr($nombre, 0, -4);
        }

        $nombre = preg_replace('/[\\\\\/:*?"<>|#%{}^~\[\]`\x00-\x1F\x7F]+/u', '-', $nombre);
        $nombre = trim(preg_replace('/\s+/u', ' ', $nombre), ' -');
        $nombre = rtrim(mb_substr($nombre, 0, 120), ' -');

        return $idAbogado.'_'.($nombre !== '' ? $nombre : 'SIN NOMBRE').$sufijo;
    }

    public function descargarPdf($id, $archivo)
    {
        $ruta = "documentos_abogados/{$id}/{$archivo}";

        if (!Storage::disk('s3')->exists($ruta)) {
            $rutaPlana = "documentos_abogados/{$archivo}";

            if (!Storage::disk('s3')->exists($rutaPlana)) {
                abort(404, 'Archivo no encontrado físicamente.');
            }

            $ruta = $rutaPlana;
        }

        return Storage::disk('s3')->response($ruta);
    }
 
}
