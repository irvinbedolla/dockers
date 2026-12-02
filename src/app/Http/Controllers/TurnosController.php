<?php

namespace App\Http\Controllers;

use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Foundation\Bus\DispatchesJobs;
use Illuminate\Foundation\Validation\ValidatesRequests;
//use Carbon\Carbon;
use Illuminate\Http\Request;

use App\Http\Controllers\Controller;
//use App\Http\Controllers\PDFController; 
use App\Models\User;
use App\Models\Turnos;
use App\Models\TurnoDisponible;
use App\Models\Poder; 
use App\Models\Pagos; 
use App\Models\Concepto;
use App\Models\DiasInhabiles;
use App\Models\Municipios;
use App\Models\Estados;
use App\Models\Deducciones;
use App\Models\DocumentosSolicitud;
use App\Models\HistorialAbogado;
use App\Models\Recepcion;
use App\Models\Sedes;
use Spatie\Permission\Models\Role;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use NumberToWords\NumberToWords; // para convertir números(cantidades) a letras
use DateTime;
use Illuminate\Support\Facades\Log;
use App\Services\RetrocesoRecorder;
use App\Services\HistorialRatificacionRecorder;
use Illuminate\Support\Facades\Mail;
use App\Support\HorarioCitas;
use SimpleSoftwareIO\QrCode\Facades\QrCode;
use Barryvdh\DomPDF\PDF;

class TurnosController extends Controller 
{

    private function inicialesDeSolicitud($solicitud): string
    {
        if (!$solicitud) {
            return '';
        }

        $userId = null;
        if (!empty($solicitud->conclucion_id)) {
            $userId = $solicitud->conclucion_id;
        } elseif (!empty($solicitud->user_id)) {
            $userId = $solicitud->user_id;
        }

        if (empty($userId)) {
            return '';
        }

        $usuario = User::select('id', 'name')->find($userId);
        return $usuario ? $this->obtenerInicialesNombre($usuario->name) : '';
    }

    private function etiquetaIniciales(?string $delegacionUsuario, string $iniciales): string
    {
        $delegacionUsuario = trim((string) $delegacionUsuario);
        $iniciales = trim($iniciales);

        if ($delegacionUsuario === '' || $iniciales === '') {
            return '';
        }

        $map = [
            'Morelia' => 'DRM',
            'Uruapan' => 'DRU',
            'Zamora' => 'DRZ',

            'Zitácuaro' => 'DRM - OAZ',
            'Sahuayo' => 'DRZ - OAS',
            'Lázaro Cárdenas' => 'DRU - OAL',
        ];

    $codigo = $map[$delegacionUsuario] ?? '';

    return $codigo !== '' ? "* {$codigo}" : '*';
    }

    public function ver_documento_subido($id)
    {
        $doc = DocumentosSolicitud::findOrFail($id);

        $candidates = [
            'documentos_ratificacion/' . $doc->id_solicitud . '/' . $doc->nombre_documento,
            'documentos_ratificacion/' . $doc->nombre_documento,
            'documentosSolicitud/' . $doc->nombre_documento,
        ];

        $path = null;
        foreach ($candidates as $candidate) {
            if (Storage::disk('s3')->exists($candidate)) {
                $path = $candidate;
                break;
            }
        }

        if (!$path) {
            abort(404, 'Documento no encontrado en almacenamiento.');
        }

        $downloadName = $doc->tipo_documentos ?: $doc->nombre_documento;
        return Storage::disk('s3')->response($path, $downloadName);
    }
    public function destroy($id)
    {
        $user = User::find($id)->delete();
        return redirect()->route('usuarios');
    }

    public function misturnos(){
        $id = auth()->user()->id;
        //$fecha_actual = date('Y-m-d');

        /////Validar si es auxiliar o exepcion /////
        $misturnos = Turnos::where('auxiliar', $id)
        ->where('estatus', 'no atendido')
        ->get();

        return view('turnos.misturnos',compact('misturnos'));
    }

    public function terminado($id)
    {
        // $id es la variable de la tabla de turnos
        //Obtenemos el id de del auxiliar que esta terminado el turno 
        $turnos = Turnos::where('id', $id)->first();
        $IDauxiliar = $turnos["auxiliar"];
       
        $fecha_actual = date('Y-m-d');
        $hora_actual  = date("H:i:s");

        $turno_update= array(
            'hora_fin'      =>  $hora_actual,
            'estatus'       => 'atendido'
        );
        $disponible_update= array(
            'estatus'       => 'Disponible'
        );

        //Se actualizan los estatus
        $turno = Turnos::find($id);
        $turno->update($turno_update);

        $persona = DB::table('turno_disponible')
        ->where('id_auxiliar', $IDauxiliar)
        ->where('fecha', $fecha_actual)
        ->update(['estatus' => 'Disponible']);

        //Se va buscar en fila si existe algun otro y se va asiganar
        if($turnos["exepcion"] == "Si"){
            $user = User::find($IDauxiliar);

            $relacionEloquent = 'roles';
            $usuariosauxiliares = User::whereHas($relacionEloquent, function ($query) {
                return $query->where('name', '=', 'Excepcion');
            })
            ->where('delegacion', $user["delegacion"])
            ->get();
            
            $turno_update= array(
                'auxiliar'       => $usuariosauxiliares[0]["id"],
                'lugar_auxiliar' => "Departamento de casos de Excepción"
            );
            $disponible_update= array(
                'estatus'       => 'Ocupado'
            );

            $turno = Turnos::find($id);
            $turno->update($turno_update);

            $persona = DB::table('turno_disponible')
            ->where('id_auxiliar', $usuariosauxiliares[0]["id"])
            ->where('fecha', $fecha_actual)
            ->update(['estatus' => 'Ocupado']);
        }
        else if($id == 3 || $id == 5 || $id ==7 ){
            $ocupados = Turnos::where('fecha', $fecha_actual)
            ->where('auxiliar', 0)
            ->where('tipo', 'Solicitud')
            ->orderBy('id', 'asc')->first();
            //Si hay fila se va asiganar el primero de la fila al axulilar libre
            if(!empty($ocupados)){
                $id_turno = $ocupados["id"]; 

                //Relacion auxiliar con usuario
                switch($IDauxiliar){
                    case 6: 
                        //Erandi
                        $lugar_auxiliar = "Auxiliar 5";
                        break;
                    case 10: 
                        //Rosario
                        $lugar_auxiliar = "Auxiliar 2";
                        break;
                    case 8: 
                        //Mayra
                        $lugar_auxiliar = "Auxiliar 3";
                        break;
                    case 9: 
                        //Luis
                        $lugar_auxiliar = "Auxiliar 4";
                        break;
                    case 3: 
                        //Yessiu
                        $lugar_auxiliar = "Auxiliar 5";
                        break;
                    case 7: 
                        //Clever
                        $lugar_auxiliar = "Auxiliar 6";
                        break;
                    case 5: 
                        //Sandra
                        $lugar_auxiliar = "Auxiliar 7";
                        break;
                    default:
                        $lugar_auxiliar = "Pendiente";
                        break;
                }
                
                $turno_update= array(
                    'auxiliar'       => $IDauxiliar,
                    'lugar_auxiliar' => $lugar_auxiliar
                );
                $disponible_update= array(
                    'estatus'       => 'Ocupado'
                );

                $turno = Turnos::find($id_turno);
                $turno->update($turno_update);

                $persona = DB::table('turno_disponible')
                ->where('id_auxiliar', $IDauxiliar)
                ->where('fecha', $fecha_actual)
                ->update(['estatus' => 'Ocupado']);
            }
        }
        else{
            $ocupados = Turnos::where('fecha', $fecha_actual)
            ->where('auxiliar', 0)
            ->orderBy('id', 'asc')->first();
            //Si hay fila se va asiganar el primero de la fila al axulilar libre
            if(!empty($ocupados)){
                $id_turno = $ocupados["id"];

                //Relacion auxiliar con usuario
                switch($IDauxiliar){
                    case 6: 
                        //Erandi
                        $lugar_auxiliar = "Auxiliar 5";
                        break;
                    case 10: 
                        //Rosario
                        $lugar_auxiliar = "Auxiliar 2";
                        break;
                    case 8: 
                        //Mayra
                        $lugar_auxiliar = "Auxiliar 3";
                        break;
                    case 9: 
                        //Luis
                        $lugar_auxiliar = "Auxiliar 4";
                        break;
                    case 3: 
                        //Yessiu
                        $lugar_auxiliar = "Auxiliar 5";
                        break;
                    case 7: 
                        //Clever
                        $lugar_auxiliar = "Auxiliar 6";
                        break;
                    case 5: 
                        //Sandra
                        $lugar_auxiliar = "Auxiliar 7";
                        break;
                    default:
                        $lugar_auxiliar = "Pendiente";
                        break;
                }
                
                $turno_update= array(
                    'auxiliar'       => $IDauxiliar,
                    'lugar_auxiliar' => $lugar_auxiliar
                );
                $disponible_update= array(
                    'estatus'       => 'Ocupado'
                );

                $turno = Turnos::find($id_turno);
                $turno->update($turno_update);

                $persona = DB::table('turno_disponible')
                ->where('id_auxiliar', $IDauxiliar)
                ->where('fecha', $fecha_actual)
                ->update(['estatus' => 'Ocupado']);
            }
        }

        return redirect()->route('misturnos');
    }

    public function turnos(){
        $id = auth()->user()->id;
        $user = User::find($id);
        $fecha_actual = date('Y-m-d');

        $turnos = DB::table('turnos')
        ->where('turnos.fecha', $fecha_actual)
        ->where('turnos.delegacion', $user["delegacion"])
        ->where('turnos.estatus','no atendido')
        ->leftjoin('users', 'users.id', '=', 'turnos.auxiliar')
        ->select('users.name','turnos.id','turnos.solicitante','turnos.fecha','turnos.hora','turnos.estatus','turnos.tipo','turnos.exepcion')
        ->get();

        
        return view('turnos.turnos',compact('turnos'));
    }

    public function estadistica(){
        $id = auth()->user()->id;
        $user = User::find($id);

        $auxiliares = User::whereHas('roles', function ($query) {
            return $query->where('name', '=', 'Auxiliar');
        })
        ->where('delegacion', $user["delegacion"])
        ->get();

        return view('turnos.estadistica',compact('auxiliares'));
    }

    public function mostrar(Request $request){
        //Voy a recibir todos los parametros en voy a realizar la consulta y mostrar los datos
        $data = $request->all();

        request()->validate([
            'fecha_inicial' => 'required|date',
            'fecha_final'   => 'required|date',
        ], $data);

        $id = auth()->user()->id;
        $user = User::find($id);


        if($data["auxiliares"] == "" && $data["tipo"] == ""){
            $suma_turnos = DB::table('turnos')
            ->where("turnos.fecha",">=",$data["fecha_inicial"])
            ->where('turnos.fecha',"<=", $data["fecha_final"])
            ->where('turnos.delegacion', $user["delegacion"])
            ->selectRaw('count(id) as total')
            ->first();

            $turnos = Turnos::where("turnos.fecha",">=",$data["fecha_inicial"])
            ->where('turnos.fecha',"<=", $data["fecha_final"])
            ->where('turnos.delegacion', $user["delegacion"])
            ->leftjoin('users', 'users.id', '=', 'turnos.auxiliar')
            ->select('users.name','turnos.id','turnos.solicitante','turnos.fecha','turnos.hora','turnos.estatus','turnos.tipo','turnos.hora_fin','turnos.updated_at')
            ->get();

            
        }
        //Solo se agrego el auxiliar
        else if($data["auxiliares"] != "" && $data["tipo"] == ""){
            $suma_turnos = DB::table('turnos')
            ->where("turnos.fecha",">=",$data["fecha_inicial"])
            ->where('turnos.fecha',"<=", $data["fecha_final"])
            ->where('turnos.auxiliar',$data["auxiliares"])
            ->where('turnos.delegacion', $user["delegacion"])
            ->selectRaw('count(id) as total')
            ->first();


            $turnos = Turnos::
            where("turnos.fecha",">=",$data["fecha_inicial"])
            ->where('turnos.fecha',"<=", $data["fecha_final"])
            ->where('turnos.auxiliar',$data["auxiliares"])
            ->where('turnos.delegacion', $user["delegacion"])
            ->leftjoin('users', 'users.id', '=', 'turnos.auxiliar')
            ->select('users.name','turnos.id','turnos.solicitante','turnos.fecha','turnos.hora','turnos.estatus','turnos.tipo','turnos.hora_fin','turnos.updated_at')
            ->get();
        }
        else if($data["auxiliares"] == "" && $data["tipo"] != ""){
            if($data["tipo"] == "exepcion"){
                $suma_turnos = DB::table('turnos')
                ->where("turnos.fecha",">=",$data["fecha_inicial"])
                ->where('turnos.fecha',"<=", $data["fecha_final"])
                ->where('turnos.exepcion',"Si")
                ->where('turnos.delegacion', $user["delegacion"])
                ->selectRaw('count(id) as total')
                ->first();

                $turnos = Turnos::
                where("turnos.fecha",">=",$data["fecha_inicial"])
                ->where('turnos.fecha',"<=", $data["fecha_final"])
                ->where('turnos.exepcion',"Si")
                ->where('turnos.delegacion', $user["delegacion"])
                ->leftjoin('users', 'users.id', '=', 'turnos.auxiliar')
                ->select('users.name','turnos.id','turnos.solicitante','turnos.fecha','turnos.hora','turnos.estatus','turnos.tipo','turnos.hora_fin','turnos.updated_at')
                ->get();
            }
            else{
                $suma_turnos = DB::table('turnos')
                ->where("turnos.fecha",">=",$data["fecha_inicial"])
                ->where('turnos.fecha',"<=", $data["fecha_final"])
                ->where('turnos.tipo',$data["tipo"])
                ->where('turnos.delegacion', $user["delegacion"])
                ->selectRaw('count(id) as total')
                ->first();


                $turnos = Turnos::
                where("turnos.fecha",">=",$data["fecha_inicial"])
                ->where('turnos.fecha',"<=", $data["fecha_final"])
                ->where('turnos.tipo',$data["tipo"])
                ->where('turnos.delegacion', $user["delegacion"])
                ->leftjoin('users', 'users.id', '=', 'turnos.auxiliar')
                ->select('users.name','turnos.id','turnos.solicitante','turnos.fecha','turnos.hora','turnos.estatus','turnos.tipo','turnos.hora_fin','turnos.updated_at')
                ->get();
            }
        }
        else{
            $suma_turnos = DB::table('turnos')
            ->where("turnos.fecha",">=",$data["fecha_inicial"])
            ->where('turnos.fecha',"<=", $data["fecha_final"])
            ->where('turnos.tipo',$data["tipo"])
            ->where('turnos.auxiliar',$data["auxiliares"])
            ->where('turnos.delegacion', $user["delegacion"])
            ->selectRaw('count(id) as total')
            ->first();


            $turnos = Turnos::
            where("turnos.fecha",">=",$data["fecha_inicial"])
            ->where('turnos.fecha',"<=", $data["fecha_final"])
            ->where('turnos.tipo',$data["tipo"])
            ->where('turnos.auxiliar',$data["auxiliares"])
            ->where('turnos.delegacion', $user["delegacion"])
            ->leftjoin('users', 'users.id', '=', 'turnos.auxiliar')
            ->select('users.name','turnos.id','turnos.solicitante','turnos.fecha','turnos.hora','turnos.estatus','turnos.tipo','turnos.hora_fin','turnos.updated_at')
            ->get();
        }

        return view('turnos.mostrar',compact('turnos','suma_turnos'));        
    }

    public function cambiar($id)
    {
        $fecha_actual = date('Y-m-d');
        $hora_actual  = date("H:i:s");
        $id_user = auth()->user()->id;
        $user = User::find($id_user);

        //Se actualizan los estatus
        $turno              = Turnos::find($id);
        $IDauxiliar         = $turno["auxiliar"];
        
        $disponibles     = TurnoDisponible::where('fecha', $fecha_actual)->where('estatus', 'Disponible')->get();
        $listado_ocupados   = array();
        $listado_auxiliares = array();
        $relacionEloquent = 'roles';
        $usuariosauxiliares = User::whereHas($relacionEloquent, function ($query) {
            return $query->where('name', '=', 'Auxiliar');
        })
        ->where('delegacion', $user["delegacion"])
        ->get();
        
        foreach($usuariosauxiliares as $token ){
            //Validar que solo sea morelia
            array_push($listado_auxiliares, $token["id"]);
        }
        //validar si hay disponibles
        $random = array_rand($listado_auxiliares);
        $nombre_usuario = User::find($listado_auxiliares[$random]);
        $lugar_auxiliar = $nombre_usuario["name"];

        $turno_update= array(
            'hora_fin'      =>  $hora_actual,
            'auxiliar'      =>  $listado_auxiliares[$random],
            'lugar_auxiliar'=>  $lugar_auxiliar
        );
        $disponible_update= array(
            'estatus'       => 'Disponible'
        );

        $turno->update($turno_update);
        $turno_disponible   = TurnoDisponible::where('id_auxiliar', $IDauxiliar)->where('fecha', $fecha_actual)->first();
        if($turno_disponible != null){
            $turno_disponible->update($disponible_update);
        }
        
        return redirect()->route('turnos.listado');
    }

    public function terminado_confirmar($id){
        $turno = Turnos::find($id);
        return view('turnos.confirmar', compact('turno'));
    }

    public function edit(Request $request)
    {
        $data = $request->all();
        $id_user = auth()->user()->id;
        $user = User::find($id_user);
        $fecha_actual = date('Y-m-d');

        $relacionEloquent = 'roles';
        $usuariosauxiliares = User::whereHas($relacionEloquent, function ($query) {
            return $query->where('name', '=', 'Excepcion');
        })
        ->where('delegacion', $user["delegacion"])
        ->get();

        $turno_update= array(
            'solicitante'   => $data["nombre"],
            'tipo'          => $data["tipo"],
            'edad'          => $data["edad"],
            'sexo'          => $data["sexo"],
            'conflicto'     => $data["conflicto"],
            'vulnerables'   => $data["vulnerables"],
            'estatus'       => "atendido"
        );

        $turno = Turnos::find($data["id"]);
        $turno->update($turno_update);

        
        $persona = DB::table('turno_disponible')
        ->where('id_auxiliar', $usuariosauxiliares[0]["id"])
        ->where('fecha', $fecha_actual)
        ->update(['estatus' => 'Ocupado']);



        return redirect()->route('misturnos');
    }

    public function cambio($id){
        $id_user = auth()->user()->id;
        $user = User::find($id_user);

        $relacionEloquent = 'roles';
        $usuariosauxiliares = User::whereHas($relacionEloquent, function ($query) {
            return $query->where('name', '=', 'Excepcion');
        })
        ->where('delegacion', $user["delegacion"])
        ->get();

        $turno_update= array(
            'auxiliar'      =>  $usuariosauxiliares[0]["id"],
            'lugar_auxiliar'=> "Departamento de Igualdad de Género"
        );

        $turno = Turnos::find($id);
        $turno->update($turno_update);

        return redirect()->route('misturnos');
    }

    public function create_publico($origen){
        // /citas/interno es para el personal: sin sesión, al login (y de
        // regreso aquí después de entrar). /citas/externo sigue siendo público.
        if ($origen === 'interno' && ! auth()->check()) {
            return redirect()->guest(route('login'));
        }

        $estados = Estados::all();
        $municipios = Municipios::all();
        return view('citas', compact('estados','municipios', 'origen'));
    }

    public function store_publico(Request $request)
    {
        $data = $request->all();
        foreach (['primero_trabajador', 'segundo_trabajador', 'trabajador', 'trabajador_curp', 'num_identificacion', 'categoria'] as $campoMayuscula) {
            if (isset($data[$campoMayuscula]) && is_string($data[$campoMayuscula])) {
                $data[$campoMayuscula] = mb_strtoupper($data[$campoMayuscula]);
            }
        }
        $año_actual = date('Y');
        $fecha_actual = date('Y-m-d');
        $hora_actual =  date("H:i:s");
        $user = 0;
        if(auth()->user()){
            $user = auth()->user()->id;
        }
        
        if(isset($data["folio"])){
            request()->validate([
                'folio'             => 'required',
                'primero_trabajador'=> 'required',
                'trabajador'        => 'required',
                'trabajador_edad'   => 'required',
                'trabajador_sexo'   => 'required',
                'trabajador_curp'   => 'required',
                'tipo_identificacion'=> 'required',
                'documentoidentificacion'=> 'required',
                'fecha_inicio'      => 'required',
                /*'fecha_termino'     => 'required',*/
                'categoria'         => 'required',
                'monto'             => 'required',
                'frecuencia'        => 'required',
                'tipo_pago'         => 'required',
                'sede'              => 'required',
                'dias'              => 'required',
                'fecha'             => 'required',
                'hora'              => 'required',
                'JLCA'              => 'required',
                'motivo'            => 'required',
                'salario'           => 'required',
                'municipio_rat'     => 'required',
                'tipo_vialidad'     => 'required',
                'vialidad_calle'    => 'required',
                'colonia'           => 'required',
                'N_Ext'             => 'required',
                'cp'                => 'required',
                'num_identificacion'=> 'required',
                'estado_rat'        => 'required',
            ], $data);
        }
        /*
        // Validar que no se excedan las 2 citas por hora
        $citasExistentes = Turnos::where('fecha', $data["fecha"])
            ->where('hora', $data["hora"])
            ->where('delegacion', $data["sede"])
            ->count();

        if ($citasExistentes >= 2) {
            return back()
                ->with('error', 'Ya se han agendado las 2 citas máximas para este horario. Por favor selecciona otro.')
                ->withInput();
        }
        */
        //Buscar la proxima fecha disponible de la sede
        $numero_consecutivo = 0;
        $consecutivo  = Turnos::latest('consecutivo')
        ->where('delegacion',$data["sede"])
        ->where('año',$año_actual)->
        first();
        if(empty($consecutivo)){
            $numero_consecutivo = 1;
        }
        else{
            $numero_consecutivo = $consecutivo["consecutivo"];
            $numero_consecutivo++;
        }

        if(isset($data["folio"])){
            $representante  = Poder::find($data["folio"]);
            $ultimoRegistro = HistorialAbogado::where('id_abogado', $data["folio"])->latest()->first();

            if(!isset($representante)){
                return back()->with('error', 'El representante legal no existe');
            }
            if($representante["tipo"] == "Fisica"){
                $email  = $representante["email_patronal"];
                $telefono = $representante["telefono_patronal"];
                $curp   = $representante["curp_patronal"];
            }
            else{
                $email  = $representante["correo_representante"];
                $telefono = $representante["numero_representante"];
                $curp   = $representante["curp_representante"];
            }
            $nombre_completo = $representante["nombres_patronal"]. ' '.$representante["primer_apellido_patronal"]. ' '.$representante["segundo_apellido_patronal"];
            $data_insertar= array(
                'consecutivo'       => $numero_consecutivo,    
                'empresa'           => $representante["nombres_patronal"],
                'primero_empresa'   => $representante["primer_apellido_patronal"],
                'segundo_empresa'   => $representante["segundo_apellido_patronal"],
                'nombre_empresa'    => $representante["nombres_patronal"],
                'primero_trabajador'=> $data["primero_trabajador"],
                'segundo_trabajador'=> $data["segundo_trabajador"] ?? null,
                'trabajador'        => $data["trabajador"],
                'edad'              => $data["trabajador_edad"],
                'sexo'              => $data["trabajador_sexo"],
                'trabajador_curp'   => $data["trabajador_curp"],
                //'documentoCurp'     => $data["documentoCurp"],
                'tipo_identificacion'=> $data["tipo_identificacion"],
                'documentoidentificacion'=> $data["documentoidentificacion"],
                'fecha_inicio'      => $data["fecha_inicio"],
                'fecha_termino'     => $data["fecha_termino"] ?? NULL,
                'categoria'         => $data["categoria"],
                'tipo_pago'         => $data["tipo_pago"],
                'monto'             => $data["monto"],
                'frecuencia'        => $data["frecuencia"],
                'dias'              => $data["dias"],
                'auxiliar'          => 0,
                'lugar_auxiliar'    => "Recepción",
                'delegacion'        => $data["sede"],
                'estatus'           => 'Confirmado',
                'exepcion'          => 'No',
                'ine'               => $representante["ineDocumento"],
                'representacion'    => $representante["representacionDocumento"],
                'email'             => $email,
                'telefono'          => $telefono,
                'JLCA'              => $data["JLCA"],
                'motivo'            => $data["motivo"],
                'curp_solicitante'  => $curp,
                'salario'           => $data["salario"],
                'municipio_rat'     => $data["municipio_rat"],
                'tipo_vialidad'     => $data["tipo_vialidad"],
                'calle'             => $data["vialidad_calle"],
                'colonia'           => $data["colonia"],
                'num_ext'           => $data["N_Ext"],
                'codigo_postal'     => $data["cp"],
                'idAbogado'         => $data["folio"],
                'user_id'           => $user ?? 0,
                'fecha'             => $data["fecha"],
                'hora'              => $data["hora"],
                'hora_fin'          => $data["hora"],
                'num_identificacion'=> $data["num_identificacion"],
                'estado_rat'        => $data["estado_rat"],
                'año'               => $año_actual,
                'id_historial'      => $ultimoRegistro->id ?? NULL,
                'nacionalidad'      => $data["nacionalidad"],
            ); 
            $nombre = $data["trabajador"];
            
        }
        else{
            $nombre_completo = $data["empresa"] . ' '. $data["primero_empresa"] . ' ' . $data["segundo_empresa"];
            $data_insertar= array(
                'consecutivo'               => $numero_consecutivo,    
                'empresa'                   => $data["empresa"],
                'primero_empresa'           => $data["primero_empresa"],
                'segundo_empresa'           => $data["segundo_empresa"],
                'nombre_empresa'            => $data["nombre_empresa"],
                'email'                     => $data["email"],
                'telefono'                  => $data["telefono"],
                'documentoIne'              => $data["documentoIne"],
                'documentoPoder'            => $data["documentoPoder"],
                'primero_trabajador'        => $data["primero_trabajador"],
                'segundo_trabajador'        => $data["segundo_trabajador"] ?? null,
                'trabajador'                => $data["trabajador"],
                'edad'                      => $data["trabajador_edad"],
                'sexo'                      => $data["trabajador_sexo"],
                'trabajador_curp'           => $data["trabajador_curp"],
                'documentoCurp'             => $data["documentoCurp"],
                'tipo_identificacion'       => $data["tipo_identificacion"],
                'documentoidentificacion'   => $data["documentoidentificacion"],
                'fecha_inicio'              => $data["fecha_inicio"],
                'fecha_termino'             => $data["fecha_termino"],
                'categoria'                 => $data["categoria"],
                'tipo_pago'                 => $data["tipo_pago"],
                'monto'                     => $data["monto"],
                'frecuencia'                => $data["frecuencia"],
                'dias'                      => $data["dias"],
                'fecha'                     => $data["fecha"],
                'hora'                      => $data["hora"],
                'hora_fin'                  => $data["hora"],
                'auxiliar'                  => 0,
                'lugar_auxiliar'            => "Recepción",
                'delegacion'                => $data["sede"],
                'estatus'                   => 'Pendiente',
                'exepcion'                  => 'No',
                'ine'                       => $data["documentoIne"],
                'representacion'            => $data["documentoPoder"],
                'email'                     => $data["email"],
                'telefono'                  => $data["telefono"],
                'JLCA'                      => $data["JLCA"],
                'motivo'                    => $data["motivo"],
                'curp_solicitante'          => $data["curp"],
                'salario'                   => $data["salario"],
                'municipio_rat'             => $data["municipio_rat"],
                'tipo_vialidad'             => $data["tipo_vialidad"],
                'calle'                     => $data["vialidad_calle"],
                'colonia'                   => $data["colonia"],
                'num_ext'                   => $data["N_Ext"],
                'codigo_postal'             => $data["cp"],
                'estado_rat'                => $data["estado_rat"],
                'año'                       => $año_actual,
                'nacionalidad'              => $data["nacionalidad"],
            ); 
            $nombre = $data["trabajador"];
            $email  = $data["email"];
            $curp   = $data["curp"];
        }

        //Variables opcionales
        if(isset($data["Aguinaldo"])){
            $data_insertar["Aguinaldo"] =  1;
        }
        if(isset($data["Vacaciones"])){
            $data_insertar["Vacaciones"] =  1;
        }
        if(isset($data["PrimaVacacional"])){
            $data_insertar["PrimaVacacional"] = 1;
        }
        if(isset($data["PagoPTU"])){
            $data_insertar["PagoPTU"] =  1;
        }
        if(isset($data["Gratificación"])){
            $data_insertar["Gratificación"] =  1;
        }
        if(isset($data["PrimaAntigüedad"])){
            $data_insertar["PrimaAntigüedad"] =  1;
        }
        if(isset($data["Otras"])){
            $data_insertar["Otras"] =  1;
        }
        if(isset($data["Especifique"])){
            $data_insertar["Especifique"] =  $data["Especifique"];
        }
        if(isset($data["cuantificacion"])){
            $data_insertar["cuantificacion"] =  $data["cuantificacion"];
        }
        if(isset($data["tipo_otros"])){
            $data_insertar["tipo_otros"] =  $data["tipo_otros"];
        }

        if(isset($data["N_Int"])){
            $data_insert["num_int"] =  $data["N_Int"];
        }

        unset($data_insertar['ine'], $data_insertar['representacion'], $data_insertar['documentoidentificacion']);
        $recepcion = null;
        if($data['origen'] === 'externo'){
            // true: cita en línea, salta los módulos con las citas en línea en pausa.
            $elegido = \App\Support\AsignadorModulos::elegir($data['sede'], 'Ratificación', $data["fecha"], $data["hora"], true);
            if (!$elegido) {
                return redirect()->back()->with('error', 'No se ha podido completar tu cita. No se ha encontrado auxiliar disponible.');
            }
            $id_aux    = $elegido->user_id;
            $modulo    = $elegido->nombre;
            $modulo_id = $elegido->id;
            $hora_fin = HorarioCitas::horaFin($data['sede'], 'Ratificación', 0, $data['hora']); //el 0 representa que no es caso de excepcion

                $direccion = HorarioCitas::DIRECCIONES_SEDES[$data['sede']];

                $data_recepcion= array(
                    'consecutivo'   => $numero_consecutivo,
                    'solicitante'   => $nombre_completo,
                    'auxiliar'      => $id_aux,
                    'lugar_auxiliar'=> $modulo,
                    'modulo_id'     => $modulo_id,
                    'origen'        => 'linea',
                    'tipo'          => 'Ratificación',
                    'fecha'         => $data['fecha'],
                    'hora'          => $data['hora'],
                    'hora_fin'      => $hora_fin,
                    'delegacion'    => $data['sede'],
                    'estatus'       => "pendiente",
                    'exepcion'      => 'No',
                    // Columna NOT NULL sin default: sin esto el INSERT falla.
                    'vulnerables'   => 'Ninguno',
                    'municipio'     => $data["municipio_rat"],
                    'correo'        => $email ,
                    'telefono'      => $telefono,
                );

                // En transacción: si el INSERT falla, también se deshace el folio
                // que se apartó en folios_citas y no quedan números saltados.
                try {
                   $recepcion = DB::transaction(fn () => Recepcion::create($data_recepcion));
                }
                catch (\Throwable $e) {
                    report($e);
                    return redirect()->back()->withInput()->with('error', 'No se ha podido completar tu cita.');
                }
                $fecha=$recepcion->fecha->format('Y-m-d');
                $hora=$recepcion->hora->format('H:i');
                $pdfCitas = $this->verDocumentoCita($recepcion->id);
                // Correo con diseño institucional y el acuse adjunto (emails.cita_agendada).
                Mail::to($email)->send(new \App\Mail\CitaAgendadaMail($pdfCitas, $recepcion));
        }
        
        $turno = Turnos::create($data_insertar);
        $id_turno = $turno->id;
        //Documentos si cargaron el folio: los del poder, con el nombre con el que
        //se guardaron en documentos_abogados/{folio}/ (verPDF los busca ahí).
        //Antes se armaba el nombre con columnas que el poder no tiene
        //(nombre_patronal, empresa) y el enlace a la INE daba 404.
        $representacion_turno = '';
        if(isset($data["folio"])){
            $nombre_ine           = $representante->ineDocumento;
            $representacion_turno = $representante->representacionDocumento ?? '';
        }
        else{
            //Se carga el INE del abogado
            $nombre_ine = $data["nombre_empresa"]."".$data["primero_empresa"]."".$data["segundo_empresa"]."-".$data["empresa"]."_IDENTIFICACION.pdf";
            $path = Storage::disk('s3')->putFileAs(
                'documentos_ratificacion/' . $id_turno, $request->file('documentoIne'), $nombre_ine
            );

            //Se carga el Poder del abogado
            $nombre_representación = $data["nombre_empresa"]."".$data["primero_empresa"]."".$data["segundo_empresa"]."-".$data["empresa"]."_PODER.pdf";
            $path = Storage::disk('s3')->putFileAs(
                'documentos_ratificacion/' . $id_turno, $request->file('documentoPoder'), $nombre_representación
            );
        }
        
        /*
        $trabajador_curp = $data["trabajador_curp"].".pdf";
        $path = Storage::disk('s3')->putFileAs(
            'documentos_ratificacion', $request->file('documentoCurp'), $trabajador_curp
        );
        */
        $trabajador_identificacion  = $data["trabajador_curp"]."_IDENTIFICACION.pdf";
        $path = Storage::disk('s3')->putFileAs(
            'documentos_ratificacion/' . $id_turno, $request->file('documentoidentificacion'), $trabajador_identificacion
        );

        $turno->update([
            'ine'                     => $nombre_ine,
            'representacion'          => $representacion_turno,
            'documentoidentificacion' => $trabajador_identificacion,
        ]);


        if(isset($data["cuantificacion"])){
            $cuantificacion  = $data["trabajador_curp"]."_CUANTIFICACION.pdf";
            $path = Storage::disk('s3')->putFileAs(
                'documentos_ratificacion/' . $id_turno, $request->file('cuantificacion'), $cuantificacion
            );
            $turno->update(['documentoCuanti' => $cuantificacion]);
        }
        if(isset($data["N_Int"])){
            $data_insert["num_int"] =  $data["N_Int"];
        }
        //Se van insetar todos los datos
       /*
        //Revisar si ya existe el correo
        $usuario = User::where('email',$email)->first();
        if(!isset($usuario)){
            $data_insertar_user= array(
                'name'              => $nombre,
                'email'             => $email,
                //'delegacion'        => $data["sede"],
                'delegacion'        => "Morelia",
                'type'              => "Seer",
                'remember_token'    => $curp,
                'profile_photo_path'=> $curp
            ); 
            //Genrar un random del uno al 100 y agregarlo a la contraseña
            $numero_aleatorio = mt_rand(1, 1000);

            //Hacemos un hash del campo que tiene el password
            $data_insertar_user['password'] = Hash::make("CCLMICHOACAN".$numero_aleatorio);
            $usuario = User::create($data_insertar_user);
            $usuario->assignRole(('Solicitante'));
            $mensaje = " el correo:".$usuario["email"]." y la contraseña:CCLMICHOACAN".$numero_aleatorio." para continuar tú trámite.";
        }
        else{
            $mensaje = " el correo:".$usuario["email"]." para continuar tú trámite.";
        }
        
        */
        
        if($data['origen'] === 'externo'){
            $turno->update(['recepcion_id' => $recepcion->id]);
            return redirect()->route('citas_exito')->with(['success' => true,'id'=>$recepcion->id,'folio' => $recepcion->folio_cita,'fecha' => $fecha,'hora' => $hora,'delegacion' => $recepcion->delegacion, 'modulo' => $recepcion->lugar_auxiliar, 'direccion' => $direccion]);
        }
        return back()->with('success', 'Debes ingresar a '. 
        ' http://siconcilio.ccl.michoacan.gob.mx/ en el apartado de buzón electrónico.'  ); 
    }

    public function pagoA_ratificacion(Request $request){
        $data = $request->all();
        Pagos::find($data["id"])
        ->update(['estatus'  => "Pagado", 'observaciones' => $data["observaciones"], 'fecha_conclucion' => \Carbon\Carbon::now()->format('Y-m-d')]);

        $pagos = Pagos::find($data["id"]);
        $id_solicitud = $pagos["id_solicitud"];
        $faltantes =  Pagos::where('id_solicitud',$id_solicitud)->where('estatus',"Pendiente")->where('tipo_pago', 'Ratificacion')->get();

        if(count($faltantes) == 0){
            Turnos::find($id_solicitud)
            ->update(['estatus' => "Concluida"]);
        }

        return redirect()->route('audiencias.cumplimiento');
    }

    /**
     * Registra como "Pagado con pena convencional" una parcialidad de ratificación
     * que antes se marcó como incumplida ("No pagado"), guardando el monto de la pena.
     */
    public function pagarConPenaRatificacion(Request $request)
    {
        $data = $request->validate([
            'id'            => 'required|integer|exists:pago_solicitud,id',
            'observaciones' => 'nullable|string',
            'monto_pc'      => 'required|numeric|min:0',
        ]);

        $pago = Pagos::where('id', $data['id'])
            ->where('tipo_pago', 'Ratificacion')
            ->where('estatus', 'No pagado')
            ->first();

        if (!$pago) {
            return redirect()->back()->with('error', 'Solo se puede pagar con pena convencional una parcialidad de ratificación en No Cumplimiento.');
        }

        $pago->update([
            'estatus'          => 'Pagado con pena convencional',
            'observaciones'    => $data['observaciones'] ?? null,
            'monto_pc'         => $data['monto_pc'],
            'user_id'          => auth()->user()->id,
            'fecha_conclucion' => \Carbon\Carbon::now()->format('Y-m-d'),
        ]);

        $faltantes = Pagos::where('id_solicitud', $pago->id_solicitud)
            ->where('tipo_pago', 'Ratificacion')
            ->where('estatus', 'Pendiente')
            ->count();

        if ($faltantes == 0) {
            Turnos::find($pago->id_solicitud)->update(['estatus' => 'Concluida']);
        }

        return redirect()->route('audiencias.cumplimiento');
    }

    public function pagarTotalRatificacion(Request $request)
    {
        $data = $request->all();
        $id = $data["id"];
        $numeroCumplimiento = $data["numero_cumplimiento"] ?? 1;

        // 1. Obtener el pago actual
        $pagoActual = Pagos::find($id);

        if (!$pagoActual) {
            return redirect()->back()->with('error', 'Registro no encontrado.');
        }

        $idSolicitud = $pagoActual->id_solicitud;
        // 2. Actualizar el pago actual seleccionado
        Pagos::find($id)->update([
            'estatus'          => "Pagado",
            'observaciones'    => $data["observaciones"],
            'fecha_conclucion' => \Carbon\Carbon::now()->format('Y-m-d')
        ]);

        // 3. Actualizar los pagos posteriores de la misma solicitud
        Pagos::where('id_solicitud', $idSolicitud)
            ->whereIn('estatus', ['Pendiente', 'Incomparecencia trabajador'])->where('tipo_pago', 'Ratificacion')
            ->update([
                'estatus'          => "Pagado",
                'observaciones'    => "Pagado en el cumplimiento #" . $numeroCumplimiento,
                'fecha_conclucion' => \Carbon\Carbon::now()->format('Y-m-d')
            ]);

        // 4. Actualizar el estatus en la tabla Turnos a 'Concluida'
        Turnos::find($idSolicitud)->update([
            'estatus' => "Concluida"
        ]);

        return redirect()->route('audiencias.cumplimiento');
    }

    public function obtenerHorario($fecha_revisar,$sede){
        $array_final = array();
        $array_horarios = array();
        $array_horarios[] = array('hora' => "09:00:00");
        $array_horarios[] = array('hora' => "10:00:00");
        $array_horarios[] = array('hora' => "11:00:00");
        $array_horarios[] = array('hora' => "12:00:00");
        $array_horarios[] = array('hora' => "13:00:00");
        $array_horarios[] = array('hora' => "14:00:00");
        $array_horarios[] = array('hora' => "15:00:00");

        //Turnos no disponibles
        $turnos = Turnos::where('fecha', $fecha_revisar)
        ->where('delegacion',$sede)
        ->select('hora')
        ->get();
        
        $contador=0;
        foreach($array_horarios as $horario){
            

            foreach($turnos as $turno){
                

                if($turno["hora"] != $horario["hora"]){
                    $contador ++;
                    array_push($array_final, $turno);
                    break;
                }


            }

        }

        return $array_horarios;
        //->where('hora', $hora_solicitud)
        //->where('delegacion', $data["sede"])->get();
        //return Municipios::where('estado', $id)->get();
    }

    public function obtenerEventos(Request $request)
    {
        $fecha_inicio = now()->format('Y-m-d');
        $fecha_fin = now()->addDays(60)->format('Y-m-d');
        $sede = $request->input('sede'); // Obtener sede de la solicitud
        $origen = $request->input('origen');

        $inhabiles = DiasInhabiles::where('centro', $sede)
            ->whereNull('user_id')
            ->where(function ($query) use ($fecha_inicio, $fecha_fin) {
                $query->where('fecha_inicio', '<=', $fecha_fin)
                    ->where('fecha_final', '>=', $fecha_inicio);
            })
            ->get();
        $maxEmpalme = $sede === 'Morelia' ?  2 : 1;
        if($origen === 'externo')
            $ocupadosQuery = Recepcion::whereBetween('fecha', [$fecha_inicio, $fecha_fin])->where('tipo', 'Ratificación')->where('delegacion', $sede)->get(['fecha', 'hora']);
        else
            $ocupadosQuery = Turnos::whereBetween('fecha', [$fecha_inicio, $fecha_fin])->where('tipo', 'Ratificación')->where('delegacion', $sede)->get(['fecha', 'hora']);
        $ocupadosCount = [];
        foreach ($ocupadosQuery as $turno) {
            $fechaTurno = \Carbon\Carbon::parse($turno->fecha)->format('Y-m-d');
            $horaTurno = \Carbon\Carbon::parse($turno->hora)->format('H:i');

            $key = $fechaTurno . 'T' . $horaTurno;
            $ocupadosCount[$key] = ($ocupadosCount[$key] ?? 0) + 1;
        }

        $todosLosEventos = [];
        $fecha = new \DateTime($fecha_inicio);
        $fin = new \DateTime($fecha_fin);

        while ($fecha <= $fin) {
            if ($fecha->format('N') < 6) { 
                
                if($fecha->format('Y-m-d') >= '2026-10-22'){
                    $slotEndDt = new \DateTime($fecha->format('Y-m-d') . ' 15:00:00');
                    $slotDt = new \DateTime($fecha->format('Y-m-d') . ' 08:30:00');
                    $slotComida =  new \DateTime($fecha->format('Y-m-d') . ' 13:30:00');
                    if($sede === 'Zamora' && $fecha->format('Y-m-d') <= '2026-10-23'){
                        $slotComida = new \DateTime($fecha->format('Y-m-d') . ' 17:40:00');
                    }
                }

                while ($slotDt <= $slotEndDt) {
                        $hora_str = $slotDt->format('H:i:s');
                        $slotStart = $fecha->format('Y-m-d') . 'T' . $slotDt->format('H:i');
                        $ahora = new DateTime();
                        $currentCita = new DateTime($slotStart);

                        // Verifica si el slot está ocupado
                        $citasExistentes = Turnos::where('fecha', $fecha->format('Y-m-d'))
                            ->where('hora', $hora_str)
                            ->where('delegacion', $sede)
                            ->count();

                        $esInhabil = false;
                        $esNoInhabil = false;
                        foreach($inhabiles as $dia){
                            $fechaInhabilInicio = $dia->fecha_inicio . 'T' . $dia->horario_inicio;
                            $fechaInhabilFinal = $dia->fecha_final . 'T' . $dia->horario_final;
                            if($slotStart >= $fechaInhabilInicio && $slotStart <= $fechaInhabilFinal){
                                if ($dia->descripcion === 'No inhabil') {
                                    $esNoInhabil = true;
                                } else {
                                    $esInhabil = true;
                                }
                                break;
                            }
                        }

                        $disponibles = 1 - $citasExistentes;
                        $ocupado = $disponibles <= 0;
                        $cantidadOcupados = $ocupadosCount[$slotStart] ?? 0;
                        if($slotDt == $slotComida ){
                            $titulo = 'No disponible';
                            $todosLosEventos[] = [
                                'title' => $titulo,
                                'start' => $slotStart,
                                'color' => '#8a959e',
                                'extendedProps' => ['estado' => 'expirado', 'espacios_disponibles' => 0]
                            ];
                        }
                        else if ($esInhabil){
                            $todosLosEventos[] = [
                                'title' => 'Inhábil',
                                'start' => $slotStart,
                                'color' => '#3B78DB',
                                'extendedProps' => ['estado' => 'inhabil', 'espacios_disponibles' => 0]
                            ];
                        }
                        else if ($esNoInhabil || $ahora > $currentCita){
                            $titulo = $esNoInhabil ? 'No disponible' : 'Expirado';
                            $todosLosEventos[] = [
                                'title' => $titulo,
                                'start' => $slotStart,
                                'color' => '#8a959e',
                                'extendedProps' => ['estado' => 'expirado', 'espacios_disponibles' => 0]
                            ];
                        }
                        else if ($cantidadOcupados > 0 && $cantidadOcupados < $maxEmpalme){
                            
                            $todosLosEventos[] = [
                                'title' =>"Disponible",
                                'start' => $slotStart,
                                'color' => '#26c03a',
                                'extendedProps' => ['estado' => 'disponible', 'espacios_disponibles' => 0]
                            ];
                        }
                        elseif ($cantidadOcupados > 0) {
                            $todosLosEventos[] = [
                                'title' => 'Ocupado',
                                'start' => $slotStart,
                                'color' => '#DA0909',
                                'extendedProps' => ['estado' => 'ocupado', 'espacios_disponibles' => 0]
                            ];
                        }   
                        else {
                            $todosLosEventos[] = [
                                'title' => "Disponible",
                                'start' => $slotStart,
                                'color' => '#26c03a',
                                'extendedProps' => ['estado' => 'disponible', 'espacios_disponibles' => $disponibles]
                            ];
                        }

                        if($slotDt->format('H:i') === $slotComida->format('H:i') ){
                            $slotDt->modify('+30 minutes');
                        }
                        else{
                            if($fecha->format('Y-m-d') >= '2026-10-19'){
                                $slotDt->modify('+50 minutes');
                            }
                            else{
                                $slotDt->modify('+60 minutes');
                            }
                        }
                        
                        
                }
            }
            $fecha->modify('+1 day');
        }

        return response()->json($todosLosEventos);
    }

    /**
     * Horas del selector de /citas/interno para un día: las de Administración →
     * Horarios, con cuántas ratificaciones (tabla turnos) hay ya en cada una.
     * Está ocupado al llenarse su cupo, y aun así se puede elegir (la vista sólo
     * avisa); un horario se
     * deja de ofrecer al terminar, no al empezar: el de las 8:30 sigue hasta
     * que den las 9:20.
     */
    public function horasRatificacion(Request $request)
    {
        $request->validate([
            'sede'  => 'required|string',
            'fecha' => 'required|date_format:Y-m-d',
        ]);

        $sede  = $request->input('sede');
        $fecha = $request->input('fecha');

        if (\Carbon\Carbon::parse($fecha)->isWeekend()) {
            return response()->json(['horas' => []]);
        }

        $config = HorarioCitas::config($sede, 'Ratificación');

        $inhabiles = DiasInhabiles::where('centro', $sede)
            ->whereNull('user_id')
            ->where('fecha_inicio', '<=', $fecha)
            ->where('fecha_final', '>=', $fecha)
            ->get();

        // Cancelar una cita no toca su turno: ese lugar ya está libre.
        $agendadas = Turnos::where('fecha', $fecha)
            ->where('delegacion', $sede)
            ->where('tipo', 'Ratificación')
            ->where('estatus', '!=', 'Archivada')
            ->where(fn ($q) => $q->whereNull('recepcion_id')
                ->orWhereNotIn('recepcion_id', Recepcion::whereIn('estatus', ['expirada', 'cancelada'])->select('id')))
            ->pluck('hora');

        $ahora = now();
        $horas = [];

        foreach (HorarioCitas::horarios($config) as $hora) {
            $fin  = \Carbon\Carbon::parse($fecha.' '.$hora)->addMinutes((int) $config->duracion);
            $slot = $fecha.'T'.$hora;

            $esInhabil = $inhabiles->contains(fn ($dia) => $slot >= $dia->fecha_inicio.'T'.($dia->horario_inicio ?? '00:00:00')
                && $slot <= $dia->fecha_final.'T'.($dia->horario_final ?? '23:59:59'));

            // Por rango y no por hora exacta: las capturadas con otro horario también cuentan.
            $ocupadas = $agendadas->filter(fn ($h) => $h >= $hora && $h < $fin->format('H:i:s'))->count();
            $lleno = $ocupadas > 0 && $ocupadas >= HorarioCitas::capacidad($config, $hora);

            $horas[] = [
                'hora'     => substr($hora, 0, 5),
                'estado'   => $esInhabil ? 'inhabil' : ($ahora >= $fin ? 'expirado' : ($lleno ? 'ocupado' : 'libre')),
                'ocupadas' => $ocupadas,
            ];
        }

        return response()->json(['horas' => $horas]);
    }

    //PDF Acuse de Ratificación
    public function VerPDF($id){
        $solicitud = Turnos::find($id);
        $montoTexto = $this->convertirNumerosALetras($solicitud->monto);
        $pdf = \PDF::loadView('PDF/ratificacion', compact('id','solicitud','montoTexto'))
        ->setPaper('a4', 'portrait')
        ->setOption('isHtml5ParserEnabled', true)
        ->setOption('isPhpEnabled', true);

        $nombreArchivo = 'ratificaion_' . $solicitud->empresa .'.pdf';

        return $pdf->stream($nombreArchivo);               
    }

    public function VerPDFConvenio($id){
        $solicitud = Turnos::find($id);

        $inicialesConcluye = $this->inicialesDeSolicitud($solicitud);
        $delegacion = $solicitud->delegacion;
        $delegadosEspeciales = [
                'Zitácuaro'        => 11,
                'Lázaro Cárdenas'  => 43,
                'Sahuayo'          => 26,
            ];

        if (array_key_exists($delegacion, $delegadosEspeciales)) {
            $delegado = User::select('id', 'name', 'delegacion')
                ->find($delegadosEspeciales[$delegacion]);
        } else {
            $delegado = User::where('delegacion', $delegacion)
                ->whereHas('roles', function ($query) {
                    $query->where('name', 'Delegado');   
            })
            ->select('users.id', 'users.name', 'users.delegacion')
            ->first();
        }
        $pagos = Pagos::where('id_solicitud', $id)->where('tipo_pago','Ratificacion')->get();
        /*$abogado  = Poder::join("turnos","turnos.idAbogado","=","abogados.idAbogado");
        $abogado = $abogado->where("turnos.id", "=", $id)
        ->first();*/

        if($solicitud->id_historial){
            $abogado = HistorialAbogado::join("turnos", "turnos.id_historial", "=", "historial_abogados.id")
            ->where("turnos.id", "=", $id)
            ->select(
                "historial_abogados.*",
                "turnos.tipo_identificacion as tipo_identificacion_turno",
                "turnos.num_identificacion as num_identificacion_turno"
            )
            ->first();
        } else {
            $abogado = Poder::join("turnos", "turnos.idAbogado", "=", "abogados.idAbogado")
            ->where("turnos.id", "=", $id)
            ->select(
                "abogados.*",
                "turnos.tipo_identificacion as tipo_identificacion_turno",
                "turnos.num_identificacion as num_identificacion_turno"
            )
            ->first();
        }

        // $abogado = Poder::where('idAbogado', $id)->get();
        //dd($abogado);
        //$prestacionesLab = Concepto::where('id_solicitud', $id)->first();
        //dd($prestaciones);
        $municipio = Municipios::find($solicitud->municipio_rat);
        $municipioEmpresa = $municipio ? $municipio->nombre : 'No definido';
        $estado = Estados::find($solicitud->estado_rat);
        $estadoEmpresa = $estado ? $estado->nombre : 'No definido';

        // Obtener prestaciones y deducciones
        $prestaciones = Concepto::where('id_solicitud', $id)->where('tipo_pago','Ratificacion')->get();
        $deducciones = Deducciones::where('id_solicitud', $id)->where('tipo_pago','Ratificacion')->get();

        $conceptosTexto = [];
        $deduccionesTexto = [];

        foreach ($prestaciones as $concepto) {
            $conceptosTexto[$concepto->id] = $this->convertirNumerosALetras($concepto->monto);
        }

        foreach ($deducciones as $deduccion) {
            $deduccionesTexto[$deduccion->id] = $this->convertirNumerosALetras($deduccion->monto);
        }

        // Neto a pagar y monto de las cláusulas QUINTA y SEXTA (ver montoConvenio()).
        [$pagoTotal, $montoConvenio] = $this->montoConvenio($prestaciones, $deducciones, $solicitud->monto);

        $dias_descanso = $solicitud->dias !== null ? 7 - $solicitud->dias : null;
        $salario_diario = $this->calcularSalarioDiario($solicitud->salario, $solicitud->frecuencia);
        $salario_mensual = $salario_diario * 30;

        $diarioTexto = $this->convertirNumerosALetras($salario_diario);
        $mensualTexto = $this->convertirNumerosALetras($salario_mensual);
        $montoTexto = $this->convertirNumerosALetras($montoConvenio);

        // Obtener el número de pagos
        $pagosDif = Pagos::join("turnos", "turnos.id", "=", "pago_solicitud.id_solicitud")
            ->where("pago_solicitud.id_solicitud", "=", $id)
            ->where("pago_solicitud.tipo_pago", "=", "Ratificacion")
            ->select(DB::raw('count(pago_solicitud.id_solicitud) as C_pagos'))
            ->first();
        $conciliador = User::join("turnos", "turnos.id_conciliador", "=", "users.id")
            ->where("turnos.id", "=", $id)
            ->select('users.name')
            ->first();

        // Descripción del tipo de identificación para los solicitantes y poderes
        $identificacionSolicitante = $solicitud->tipo_identificacion;
        $descripcionIdentificacionS = $this->descripcionIdentificacion($identificacionSolicitante);
        $identificacionPoder = $abogado->tipo_identificacion;
        $descripcionIdentificacionP = $this->descripcionIdentificacion($identificacionPoder);

        $inicialesConcluye = $this->inicialesDeSolicitud($solicitud);
        $etiquetaIniciales = $this->etiquetaIniciales($solicitud->delegacion ?? null, $inicialesConcluye);

        $html = view('PDF/convenioRatificacion', 
            compact(
                'id', 'solicitud', 'dias_descanso', 'salario_diario', 'salario_mensual', 'pagos', 
                'diarioTexto', 'mensualTexto', 'montoTexto', 'conceptosTexto', 'deduccionesTexto', 
                'pagosDif', 'conciliador', 'abogado', 'municipioEmpresa', 'estadoEmpresa', 'pagoTotal', 
                'descripcionIdentificacionS', 'descripcionIdentificacionP','prestaciones','deducciones','delegado',
                'inicialesConcluye', 'etiquetaIniciales', 'montoConvenio'
            )
        )->render();

        $pdf = \PDF::loadHTML($html)
            ->setPaper('a4', 'portrait')
            ->setOption('isHtml5ParserEnabled', true)
            ->setOption('isPhpEnabled', true);

        return $pdf->stream('Convenio_terminacion_'. $solicitud->trabajador .'.pdf');      
    }

    public function calcularSalarioDiario($salario, $frecuencia) {
        switch ($frecuencia) {
            case 'Diario':
                return $salario;
            case 'Semanal':
                return $salario / 7; 
            case 'Quincenal':
                return $salario / 15; 
            case 'Mensual':
                return $salario / 30;
            default:
                return 0;
        }
    }

    /**
     * Monto del convenio de una ratificación: el neto de lo que se capturó al
     * concluir (prestaciones menos deducciones), redondeado a centavos. Es lo
     * mismo que la tabla "Neto a pagar", así que las cláusulas, la letra y la
     * tabla siempre dicen la misma cantidad.
     *
     * turnos.monto es el "monto total del convenio" que se capturó en la
     * solicitud y no se actualiza si al concluir cambian los conceptos o se
     * agregan deducciones; sólo se usa si la ratificación no tiene conceptos.
     *
     * @return array{0: float, 1: float} [neto a pagar, monto del convenio]
     */
    private function montoConvenio($prestaciones, $deducciones, $montoCapturado): array
    {
        $neto = round((float) $prestaciones->sum('monto') - (float) $deducciones->sum('monto'), 2);

        return [$neto, $prestaciones->isNotEmpty() ? $neto : round((float) $montoCapturado, 2)];
    }

    private function convertirNumerosALetras($valor) {
        // Ver App\Support\MontoEnLetras: redondea a centavos antes de pasar a letra.
        return \App\Support\MontoEnLetras::texto($valor, true);
    }

    private function obtenerInicialesNombre(?string $nombre): string
    {
        $nombre = trim((string) $nombre);
        if ($nombre === '') {
            return '';
        }

        $partes = preg_split('/\s+/u', $nombre, -1, PREG_SPLIT_NO_EMPTY);
        if (!$partes) {
            return '';
        }

        $iniciales = '';
        foreach ($partes as $parte) {
            $iniciales .= mb_substr($parte, 0, 1, 'UTF-8');
        }

        return mb_strtolower($iniciales, 'UTF-8');
    }

    //PDF Acta de multa
    public function VerPDFMulta($id){
        $solicitud = Turnos::find($id);

        $html = view('PDF/ActaMulta', compact('id', 'solicitud'))->render();

        $pdf = \PDF::loadHTML($html)
            ->setPaper('a4', 'portrait')
            ->setOption('isHtml5ParserEnabled', true)
            ->setOption('isPhpEnabled', true); 

        $nombreArchivo = 'multa_' . $solicitud->empresa .'.pdf';
        return $pdf->stream($nombreArchivo);                  
    }

    //PDF Acta por falta de interés
    public function VerPDFInteres($id){
        $solicitud = Turnos::find($id);
        $conciliador  = User::join("turnos","turnos.id_conciliador","=","users.id");
        $conciliador = $conciliador->where("turnos.id", "=", $id)
        ->select('users.name')
        ->first();

        $html = view('PDF/ActaFaltaInteres', compact('id', 'solicitud','conciliador'))->render();

        $pdf = \PDF::loadHTML($html)
            ->setPaper('a4', 'portrait')
            ->setOption('isHtml5ParserEnabled', true)
            ->setOption('isPhpEnabled', true); 

        $nombreArchivo = 'falta_de_interes_' . $solicitud->trabajador .'.pdf';
        return $pdf->stream($nombreArchivo);                  
    }

    //PDF Constancia de cumplimiento
    public function VerPDFCumplimiento($id){
        $solicitud = Turnos::find($id);
        $inicialesConcluye = $this->inicialesDeSolicitud($solicitud);
        $etiquetaIniciales = $this->etiquetaIniciales($solicitud->delegacion ?? null, $inicialesConcluye);
        $pagos = Pagos::where('id_solicitud', $id)->where('tipo_pago','Ratificacion')->get();
        $conciliador  = User::join("turnos","turnos.id_conciliador","=","users.id");
        $conciliador = $conciliador->where("turnos.id", "=", $id)
        ->select('users.name')
        ->first();
        $delegacion = $solicitud->delegacion;
        $delegadosEspeciales = [
                'Zitácuaro'        => 11,
                'Lázaro Cárdenas'  => 43,
                'Sahuayo'          => 26,
            ];

        if (array_key_exists($delegacion, $delegadosEspeciales)) {
            $delegado = User::select('id', 'name', 'delegacion')
                ->find($delegadosEspeciales[$delegacion]);
        } else {
            $delegado = User::where('delegacion', $delegacion)
                ->whereHas('roles', function ($query) {
                    $query->where('name', 'Delegado');
                })
                ->select('users.id', 'users.name', 'users.delegacion')
                ->first();
        }
        $pagos = $this->calcularMontoCumplimiento($pagos);

    $html = view('PDF/ConstanciaCumplimiento', compact('id', 'solicitud','conciliador','pagos','delegado','inicialesConcluye','etiquetaIniciales'))->render();

        $pdf = \PDF::loadHTML($html)
            ->setPaper('a4', 'portrait')
            ->setOption('isHtml5ParserEnabled', true)
            ->setOption('isPhpEnabled', true); 

        $nombreArchivo = 'constancia_de_cumplimiento_' . $solicitud->trabajador .'.pdf';
        return $pdf->stream($nombreArchivo);                  
    }

    //PDF Acta de Audiencia
    public function VerPDFAudiencia($id){
        $solicitud = Turnos::find($id);
        $inicialesConcluye = $this->inicialesDeSolicitud($solicitud);
        $etiquetaIniciales = $this->etiquetaIniciales($solicitud->delegacion ?? null, $inicialesConcluye);
        $pagos = Pagos::where('id_solicitud', $id)->where('tipo_pago','Ratificacion')->get();

        if($solicitud->id_historial){
            $abogado = HistorialAbogado::join("turnos", "turnos.id_historial", "=", "historial_abogados.id")
            ->where("turnos.id", "=", $id)
            ->select(
                "historial_abogados.*",
                "turnos.tipo_identificacion as tipo_identificacion_turno",
                "turnos.num_identificacion as num_identificacion_turno"
            )
            ->first();
        } else {
            $abogado = Poder::join("turnos", "turnos.idAbogado", "=", "abogados.idAbogado")
            ->where("turnos.id", "=", $id)
            ->select(
                "abogados.*",
                "turnos.tipo_identificacion as tipo_identificacion_turno",
                "turnos.num_identificacion as num_identificacion_turno"
            )
            ->first();
        }

        //$prestacionesLab = Concepto::where('id_solicitud', $id)->first();
        $prestaciones = Concepto::where('id_solicitud', $id)->where('tipo_pago','Ratificacion')->get();
        $deducciones = Deducciones::where('id_solicitud', $id)->where('tipo_pago','Ratificacion')->get();

        $conceptosTexto = [];
        $deduccionesTexto = [];

        foreach ($prestaciones as $concepto) {
            $conceptosTexto[$concepto->id] = $this->convertirNumerosALetras($concepto->monto);
        }

        foreach ($deducciones as $deduccion) {
            $deduccionesTexto[$deduccion->id] = $this->convertirNumerosALetras($deduccion->monto);
        }

        $totalPrestaciones = $prestaciones->sum('monto');
        $totalDeducciones = $deducciones->sum('monto');
        //Total a pagar
        $pagoTotal= $totalPrestaciones-$totalDeducciones;
        $conciliador  = User::join("turnos","turnos.id_conciliador","=","users.id");
        $conciliador = $conciliador->where("turnos.id", "=", $id)
        ->select('users.name')
        ->first();
        
        //Descripción del tipo de identificación para los solicitantes
        $identificacionSolicitante = $solicitud->tipo_identificacion;
        $descripcionIdentificacionS = $this->descripcionIdentificacion($identificacionSolicitante);

        //Descripción del tipo de identificación para los poderes
        $identificacionPoder = $abogado->tipo_identificacion;
        $descripcionIdentificacionP = $this->descripcionIdentificacion($identificacionPoder);

    $html = view('PDF/ActaAudiencia', compact('id','solicitud','conciliador','prestaciones','deducciones','deduccionesTexto','pagoTotal','descripcionIdentificacionS',
    'descripcionIdentificacionP','abogado','conceptosTexto','inicialesConcluye','etiquetaIniciales'))->render();

        $pdf = \PDF::loadHTML($html)
            ->setPaper('a4', 'portrait')
            ->setOption('isHtml5ParserEnabled', true)
            ->setOption('isPhpEnabled', true); 

        $nombreArchivo = 'acta_de_audiencia_' . $solicitud->trabajador .'.pdf';
        return $pdf->stream($nombreArchivo);                  
    }

    //PDF Constancia de Incumplimiento
    public function VerPDFIncumplimiento($id){
        $solicitud = Turnos::find($id);
        $inicialesConcluye = $this->inicialesDeSolicitud($solicitud);
        $etiquetaIniciales = $this->etiquetaIniciales($solicitud->delegacion ?? null, $inicialesConcluye);
        $pagos = Pagos::find($id);
       
        $conciliador  = User::join("turnos","turnos.id_conciliador","=","users.id");
        $conciliador = $conciliador->where("turnos.id", "=", $id)
        ->select('users.name')
        ->first();
        $salario_diario = $this->calcularSalarioDiario($solicitud->salario, $solicitud->frecuencia);

    $html = view('PDF/Incumplimiento', compact('id', 'solicitud','conciliador','salario_diario','pagos','inicialesConcluye','etiquetaIniciales'))->render();

        $pdf = \PDF::loadHTML($html)
            ->setPaper('a4', 'portrait')
            ->setOption('isHtml5ParserEnabled', true)
            ->setOption('isPhpEnabled', true); 

        $nombreArchivo = 'constancia_de_incumplimiento_'  .'.pdf';
        return $pdf->stream($nombreArchivo);                  
    }

    //PDF Constancia de Incumplimiento Parcial
    public function VerPDFInParcial($id){
        $pagos = Pagos::find($id);
        $solicitud = Turnos::find($pagos["id_solicitud"]);
        $inicialesConcluye = $this->inicialesDeSolicitud($solicitud);
        $etiquetaIniciales = $this->etiquetaIniciales($solicitud->delegacion ?? null, $inicialesConcluye);
        $salario_diario = $this->calcularSalarioDiario($solicitud->salario, $solicitud->frecuencia);

        $conciliador  = User::join("turnos","turnos.id_conciliador","=","users.id");
        $conciliador = $conciliador->where("turnos.id_conciliador", "=", $solicitud["id_conciliador"])
        ->select('users.name')
        ->first();
        
    $html = view('PDF/incumplimientoParcial', compact('id', 'solicitud','conciliador','pagos','salario_diario','inicialesConcluye','etiquetaIniciales'))->render();

        $pdf = \PDF::loadHTML($html)
            ->setPaper('a4', 'portrait')
            ->setOption('isHtml5ParserEnabled', true)
            ->setOption('isPhpEnabled', true); 

        $nombreArchivo = 'constancia_de_incumplimiento_parcial'  .'.pdf';
        return $pdf->stream($nombreArchivo);                  
    }

    //PDF Constancia de Pago Parcial
    public function VerPDFPagos($id){
        $pagos = Pagos::find($id);
        $parcialidades = Pagos::where('id_solicitud', $pagos->id_solicitud)->where('tipo_pago', 'Ratificacion')->get();
        $solicitud = Turnos::find($pagos["id_solicitud"]);
        $inicialesConcluye = $this->inicialesDeSolicitud($solicitud);
        $etiquetaIniciales = $this->etiquetaIniciales($solicitud->delegacion ?? null, $inicialesConcluye);
        $pagosDif = Pagos::where('id_solicitud', $pagos->id_solicitud)->count();
        $conciliador  = User::join("turnos","turnos.id_conciliador","=","users.id");
        $conciliador = $conciliador->where("turnos.id_conciliador", "=", $solicitud["id_conciliador"])
        ->select('users.name')
        ->first();
        $delegacion = $solicitud->delegacion;
        $delegadosEspeciales = [
                'Zitácuaro'        => 11,
                'Lázaro Cárdenas'  => 43,
                'Sahuayo'          => 26,
            ];

        if (array_key_exists($delegacion, $delegadosEspeciales)) {
            $delegado = User::select('id', 'name', 'delegacion')
                ->find($delegadosEspeciales[$delegacion]);
        } else {
            $delegado = User::where('delegacion', $delegacion)
                ->whereHas('roles', function ($query) {
                    $query->where('name', 'Delegado');
                })
                ->select('users.id', 'users.name', 'users.delegacion')
                ->first();
        }

        $pagoCumplimiento = $parcialidades->first(function ($parcialidad) {
            return str_contains($parcialidad->observaciones ?? '', 'Pagado en el cumplimiento');
        });
        
        $indiceCumplimiento = null;

        if ($pagoCumplimiento) {
            preg_match('/#(\d+)/', $pagoCumplimiento->observaciones, $coincidencia);

            $indiceCumplimiento = isset($coincidencia[1])
                ? (int) $coincidencia[1]
                : null;
            
                if($pagos->id === $parcialidades[$indiceCumplimiento -1]->id){
                    $monto_solicitud = $pagos->monto;

                    $monto_solicitud += $parcialidades
                        ->filter(function ($solicitud) {
                            return str_contains(
                                $solicitud->observaciones ?? '',
                                'Pagado en el cumplimiento'
                            );
                        })
                        ->sum('monto');
                    $pagos->monto = $monto_solicitud;
                }
            
        }


    $html = view('PDF/pagosParciales', compact('id','solicitud','conciliador','pagos','pagosDif','delegado','inicialesConcluye','etiquetaIniciales'))->render();

        $pdf = \PDF::loadHTML($html)
            ->setPaper('a4', 'portrait')
            ->setOption('isHtml5ParserEnabled', true)
            ->setOption('isPhpEnabled', true); 

        $nombreArchivo = 'constancia_de_pago_'  .'.pdf';
        return $pdf->stream($nombreArchivo);                  
    }
    
    public function index_empresa(){
        $id = auth()->user()->id;
        $user = User::find($id);

        $solicitudes = Turnos::join('users','turnos.curp_solicitante','=','users.profile_photo_path')
        ->where('turnos.tipo','Ratificación')
        ->where('turnos.curp_solicitante',$user["profile_photo_path"])
        ->select('turnos.id','turnos.fecha','turnos.empresa','turnos.trabajador','turnos.telefono','turnos.email','turnos.estatus')
        ->get();
        return view('/solicitudes/misratificaciones',compact('solicitudes'));
    }

    public function indexr(){
        $solicitudes = Turnos::where('tipo','Ratificación')
        ->whereIn('estatus', ['Pendiente', 'Prevencion'])
        ->get();
        return view('/ratificaciones/indexr',compact('solicitudes'));
    }

    public function aceptacion($id){
        $turno = Turnos::find($id);

        $listado_auxiliares = array();
        $relacionEloquent = 'roles';
        $usuariosauxiliares = User::whereHas($relacionEloquent, function ($query) {
            return $query->where('name', '=', 'Auxiliar');
        })
        ->where('delegacion', $turno["delegacion"])
        ->get();
        
        foreach($usuariosauxiliares as $token ){
            //Validar que solo sea morelia
            array_push($listado_auxiliares, $token["id"]);
        }
        //validar si hay disponibles
        $random = array_rand($listado_auxiliares);
        $conciliador = $listado_auxiliares[$random];        
        $user = User::find($conciliador);
        $expediente = $this->GeneraExpediente($turno["consecutivo"],$turno["delegacion"]);

        Turnos::find($id)->update(['auxiliar' => $user["id"],'lugar_auxiliar' => $user["name"],'estatus' => 'Confirmado','NUE' => $expediente, 'id_conciliador' => $user["id"]]);
        return redirect()->route('Ratificacion');
    }

    public function guardar_rechazo(Request $request){
        $data = $request->all();
        Turnos::find($data["id"])->update(['estatus' => 'Prevencion','observaciones' => $data["observaciones"]]);

        return redirect()->route('Ratificacion');
    }

    public function revisar_ratificaciones_hoy(){
        $id = auth()->user()->id;
        $user = User::find($id);
        $fecha_actual = date('Y-m-d');

        $solicitudes = Turnos::where('tipo','Ratificación')
        /*->where('auxiliar',$user["id"])
        ->where('estatus','Confirmado')
        ->orwhere('estatus','Concluida')
        ->orwhere('estatus','Concluida Pagos')
        ->orwhere('estatus','Incumplimiento')
        ->orwhere('estatus','Archivada')
        */
        ->where('fecha',$fecha_actual)
        ->get();
        
        return view('/solicitudes/indexauxiliar',compact('solicitudes'));
    }

    public function concluir_ratificaciones($id){
        $id_usuario = auth()->user()->id;
        $user = User::find($id_usuario);
        $sede = $user->delegacion;

        $roles = Role::pluck('name','name')->all();
        $userRole = $user->roles->pluck('name')->all();
        $relacionEloquent = 'roles';

        if($sede == "Morelia" || $sede =='Zitácuaro'){
            $delegaciones = ['Morelia', 'Zitácuaro'];
        }else if($sede == "Uruapan" || $sede == "Lázaro Cárdenas"){
            $delegaciones = ['Uruapan', 'Lázaro Cárdenas'];
        }else if($sede == "Zamora" || $sede =='Sahuayo'){
            $delegaciones = ['Zamora', 'Sahuayo'];
        }

        $conciliadores = User::whereHas($relacionEloquent, function ($query) {
            return $query->where('name', '=', 'Conciliador');
        })
        ->whereIn('delegacion', $delegaciones)
        ->where('estatus', 'Activo')
        ->get();
        $turno = Turnos::find($id);
        $motivo = $turno ? $turno->motivo : null;
        return view('/ratificaciones/concluir',compact('id','conciliadores', 'turno', 'motivo'));
    }

    public function consultar_ratificaciones($id){
        $folio = Turnos::find($id);
        //Validar si existe el abogado
        $id_usuario = auth()->user()->id;
        $user = User::find($id_usuario);
        $roles = Role::pluck('name','name')->all();
        $userRole = $user->roles->pluck('name')->all();
        
        $representante = Poder::find($folio["idAbogado"]);
        if(isset($representante)){
            $ruta_abogado = 'documentos_abogados';
            $tipo_doc_abogado = 'poder';
            $id_doc_abogado = $folio->idAbogado;
        }
        else{
            $ruta_abogado = 'documentos_ratificacion';
            $tipo_doc_abogado = 'ratificacion';
            $id_doc_abogado = $folio->id;
        }
        //dd($ruta_abogado);
        return view('/ratificaciones/verratificacion',compact('folio','ruta_abogado','tipo_doc_abogado','id_doc_abogado','userRole','representante'));
    }

    public function detalle_ratificacion($id){
        abort_if(auth()->user()->hasAnyRole(['Solicitante', 'Administrador Solicitante']), 403);

        $folio = Turnos::findOrFail($id);
        $representante = $folio->idAbogado ? Poder::find($folio->idAbogado) : null;
        $conciliador = $folio->id_conciliador ? User::whereKey($folio->id_conciliador)->value('name') : null;

        $tipo_doc_abogado = $representante ? 'poder' : 'ratificacion';
        $id_doc_abogado   = $representante ? $folio->idAbogado : $folio->id;

        $cumplimientos = Pagos::where('id_solicitud', $folio->id)
            ->where('tipo_pago', 'Ratificacion')
            ->orderBy('fecha')->orderBy('hora')->orderBy('id')
            ->get();

        $pagados = ['Pagado', 'Pagado con pena convencional'];
        $resumen = [
            'total'      => $cumplimientos->sum('monto'),
            'pagado'     => $cumplimientos->whereIn('estatus', $pagados)->sum('monto'),
            'pendiente'  => $cumplimientos->where('estatus', 'Pendiente')->sum('monto'),
            'pendientes' => $cumplimientos->where('estatus', 'Pendiente')->count(),
        ];

        return view('ratificaciones.detalle', compact(
            'folio', 'representante', 'conciliador', 'tipo_doc_abogado', 'id_doc_abogado', 'cumplimientos', 'resumen'
        ));
    }

    public function editar_ratificaciones(Request $request){
        $data = $request->all();
        $id_usuario = auth()->user()->id;
        $user = User::find($id_usuario);
        $roles = Role::pluck('name','name')->all();
        $userRole = $user->roles->pluck('name')->all();
        
        //Validar si existe el documnento nuevo
        if(isset($data["documentoIne"])){
            $nombre_ine = $data["nombres"]."".$data["primer_apellido"]."".$data["segundo_apellido"]."-".$data["empresa"]."_IDENTIFICACION.pdf";
            $path = Storage::disk('s3')->putFileAs(
                'documentos_ratificacion/' . $data["id"], $request->file('documentoIne'), $nombre_ine
            );
        }
        if(isset($data["documentoRepresentacion"])){
            $nombre_representación = $data["nombre_empresa"]."".$data["primero_empresa"]."".$data["segundo_empresa"]."-".$data["empresa"]."_PODER.pdf";
            $path = Storage::disk('s3')->putFileAs(
                'documentos_ratificacion/' . $data["id"], $request->file('documentoRepresentacion'), $nombre_representación
            );
        }
        if(isset($data["documentoCurp"])){
            $trabajador_curp = $data["trabajador_curp"].".pdf";
            $path = Storage::disk('s3')->putFileAs(
                'documentos_ratificacion/' . $data["id"], $request->file('documentoCurp'), $trabajador_curp
            );
        }
        if(isset($data["documentoidentificacion"])){
            $trabajador_identificacion = $data["trabajador_curp"]."_IDENTIFICACION.pdf";
            $path = Storage::disk('s3')->putFileAs(
                'documentos_ratificacion/' . $data["id"], $request->file('documentoidentificacion'), $trabajador_identificacion
            );
        }
        //Variables opcionales
        if(isset($data["Aguinaldo"]) && $data["motivo"] == "Pago de prestaciones"){
            $Aguinaldo =  1;
        }
        else{
            $Aguinaldo =  0;
        }
        if(isset($data["Vacaciones"]) && $data["motivo"] == "Pago de prestaciones"){
            $Vacaciones =  1;
        }
        else{
            $Vacaciones =  0;
        }
        if(isset($data["PrimaVacacional"]) && $data["motivo"] == "Pago de prestaciones"){
            $PrimaVacacional = 1;
        }
        else{
            $PrimaVacacional = 0;
        }
        if(isset($data["PagoPTU"]) && $data["motivo"] == "Pago de prestaciones"){
            $PagoPTU =  1;
        }
        else{
            $PagoPTU = 0;
        }
        if(isset($data["Gratificación"]) && $data["motivo"] == "Pago de prestaciones"){
            $Gratificación =  1;
        }
        else{
            $Gratificación = 0;
        }
        if(isset($data["PrimaAntigüedad"]) && $data["motivo"] == "Pago de prestaciones"){
            $PrimaAntigüedad =  1;
        }
        else{
            $PrimaAntigüedad = 0;
        }
        if(isset($data["Otras"]) && $data["motivo"] == "Pago de prestaciones"){
            $Otras =  1;
        }
        else{
            $Otras =  0;
        }
        if(isset($data["Especifique"]) && $data["motivo"] == "Pago de prestaciones"){
            $Especifique =  $data["Especifique"];
        }
        else{
            $Especifique = 0;
        }
        //Agregar todos los campos de la tabla turnos
        if($userRole[0] == "Solicitante"){
            $data_update = Turnos::find($data["id"])
            ->update([
                //'empresa'                       => $data["empresa"],
                //'primero_empresa'               => $data["primero_empresa"],
                //'segundo_empresa'               => $data["segundo_empresa"],
                //'nombre_empresa'                => $data["nombre_empresa"],
                //'curp_solicitante'              => $data["curp_solicitante"],
                //'telefono'                      => $data["telefono"],
                'trabajador'                    => $data["nombre_trabajador"],
                'primero_trabajador'            => $data["primer_apellidot"],
                'segundo_trabajador'            => $data["segundo_apellidot"],
                'edad'                          => $data["edad"],
                'sexo'                          => $data["sexo"],
                'trabajador_curp'               => $data["trabajador_curp"],
                'email'                         => $data["email"],
                'telefono'                      => $data["telefono"],
                'tipo_identificacion'           => $data["tipo_identificacion"],
                'fecha_inicio'                  => $data["fecha_inicio"],
                'fecha_termino'                 => $data["fecha_termino"],
                'categoria'                     => $data["categoria"],
                'frecuencia'                    => $data["frecuencia"],
                'salario'                       => $data["salario"],
                'dias'                          => $data["dias"],
                'motivo'                        => $data["motivo"],
                'Aguinaldo'                     => $Aguinaldo,
                'Vacaciones'                    => $Vacaciones,
                'PrimaVacacional'               => $PrimaVacacional,
                'PagoPTU'                       => $PagoPTU,
                'Gratificación'                 => $Gratificación,
                'PrimaAntigüedad'               => $PrimaAntigüedad,
                'Otras'                         => $Otras,
                'Especifique'                   => $Especifique,
                'monto'                         => $data["monto"],
                'tipo_pago'                     => $data["tipo_pago"],
                'estatus'                       => 'Pendiente',
            ]);
        }
        else{
            $data_update = Turnos::find($data["id"])
            ->update([
                //'empresa'                       => $data["empresa"],
                //'primero_empresa'               => $data["primero_empresa"],
                //'segundo_empresa'               => $data["segundo_empresa"],
                //'nombre_empresa'                => $data["nombre_empresa"],
                //'curp_solicitante'              => $data["curp_solicitante"],
                //'telefono'                      => $data["telefono"],
                'trabajador'                    => $data["nombre_trabajador"],
                'primero_trabajador'            => $data["primer_apellidot"],
                'segundo_trabajador'            => $data["segundo_apellidot"],
                'edad'                          => $data["edad"],
                'sexo'                          => $data["sexo"],
                'trabajador_curp'               => $data["trabajador_curp"],
                'email'                         => $data["email_trabajador"],
                'tipo_identificacion'           => $data["tipo_identificacion"],
                'fecha_inicio'                  => $data["fecha_inicio"],
                'fecha_termino'                 => $data["fecha_termino"],
                'categoria'                     => $data["categoria"],
                'frecuencia'                    => $data["frecuencia"],
                'salario'                       => $data["salario"],
                'dias'                          => $data["dias"],
                'motivo'                        => $data["motivo"],
                'Aguinaldo'                     => $Aguinaldo,
                'Vacaciones'                    => $Vacaciones,
                'PrimaVacacional'               => $PrimaVacacional,
                'PagoPTU'                       => $PagoPTU,
                'Gratificación'                 => $Gratificación,
                'PrimaAntigüedad'               => $PrimaAntigüedad,
                'Otras'                         => $Otras,
                'Especifique'                   => $Especifique,
                'monto'                         => $data["monto"],
                'tipo_pago'                     => $data["tipo_pago"],
                'observaciones'                 => $data["observaciones"],
            ]);
        }

        if($userRole[0] == "Auxiliar")
            return redirect()->route('ratificacion_atender');
        else if($userRole[0] == "Solicitante")
            return redirect()->route('ratificacion');
        else if($userRole[0] == "Administrador Solicitante")
            return redirect()->route('Ratificacion');
    }
    
    public function guardar_manifestacion(Request $request){
        $data = $request->all();
        $id_usuario = auth()->user()->id;
        $user = User::find($id_usuario);
        $sede = $user->delegacion;

        //Regresar error si faltan fechas de pago o conceptos (antes de guardar nada)
        if(!isset($data["dias_pagos"])){
            return back()->withErrors('Debes agregar por lo menos una fecha de pago.');
        }
        if(!isset($data["tipo_pago"])){
            return back()->withErrors('Debes agregar por lo menos un concepto de pago.');
        }

        // Todo va en una transacción: si algo falla no quedan pagos/conceptos sueltos
        // con la ratificación aún en "Confirmado". El lockForUpdate + la revisión del
        // estatus evitan que un doble envío (doble clic, otra pestaña) duplique registros.
        $concluida = DB::transaction(function () use ($data, $sede, $id_usuario) {
            $turno = Turnos::lockForUpdate()->find($data["id"]);
            if(!$turno || $turno->estatus !== "Confirmado"){
                return false;
            }

            $conteo = count($data["dias_pagos"]);
            for($i = 0; $i < $conteo; $i++) {
                $data_citado = [
                    'id_solicitud'  => $data["id"],
                    'fecha'         => $data["dias_pagos"][$i],
                    'hora'          => $data["hora_pagos"][$i], 
                    'monto'         => $data["monto_pagos"][$i], 
                    'descripcion'   => $data["descripcion_pagos"][$i],
                    'estatus'       => "Pendiente", 
                    'tipo_pago'     => "Ratificacion",
                    'delegacion'    => $sede,              
                ];
                Pagos::create($data_citado);
            }

            $tiposPago = $data["tipo_pago"];
            $cont = count($data["monto_pago"]);
            $otrasPrestaciones = $data["otra_prestacion"] ?? [];
        
            for($i = 0; $i < $cont; $i++) {
                $descripcion = $tiposPago[$i];
                if ($descripcion === "Otras" && isset($otrasPrestaciones[$i]) && !empty(trim($otrasPrestaciones[$i]))) {
                    $descripcion = trim($otrasPrestaciones[$i]);
                }
                
                $data_citado = [
                    'id_solicitud'  => $data["id"], 
                    'monto'         => $data["monto_pago"][$i], 
                    'descripcion'   => $descripcion,
                    'tipo_pago'     => "Ratificacion"
                ];
                Concepto::create($data_citado);
            }

            if(isset($data["descripcion_deduccion"])){
                $cont = count($data["descripcion_deduccion"]);
                for($i = 0; $i < $cont; $i++) {
                    $data_deduccion = [
                        'id_solicitud'  => $data["id"], 
                        'monto'         => $data["monto_deduccion"][$i], 
                        'descripcion'   => $data["descripcion_deduccion"][$i],
                        'tipo_pago'     => "Ratificacion"
                    ];
                    Deducciones::create($data_deduccion);
                }
            }

            if($conteo >= 2){
                $estatus = "Concluida Pagos";
            }
            else{
                $estatus = "Concluida";
            }

            //Generar numero de expediente
            $expediente = $this->GeneraExpediente($turno["consecutivo"],$turno["delegacion"]);

            $updateData = [
                'resolucion_primera'        => $data["primera"],
                //'resolucion_trabajadores' => $data["trabajadores"],
                'resolucion_justificacion'  => $data["justificacion"],
                'resolucion_segunda'        => $data["segunda"],
                'vacaciones_dias'           => $data["vacaciones"],
                'aguinaldo_dias'            => $data["aguinaldo"],
                'otros_dias'                => $data["otros"],
                'horario'                   => $data["horario"],
                'comida'                    => $data["comida"],
                /*'domicilio'               => $data["domicilio"],*/
                'NUE'                       => $expediente,
                'id_conciliador'            => $data["conciliador_id"],
                'user_id'                   => $id_usuario,
                'estatus'                   => $estatus,
                'conclucion_id'             => $id_usuario,
                'fecha_conclucion'          => \Carbon\Carbon::now()->format('Y-m-d'),
            ];

            if (!empty($data["year_ptu"])) {
                $updateData['year_ptu'] = (int) $data["year_ptu"][array_key_first($data["year_ptu"])];
            }

            $turno->update($updateData);

            return true;
        });

        if(!$concluida){
            return redirect()->route('todas_ratificaciones')
                ->withErrors('Esta ratificación ya fue concluida o ya no está en estatus Confirmado; no se guardó de nuevo.');
        }
        
        $id_solicitud =  $data["id"];
        if($data["valor"] == 1){
            //session()->flash('show_modal', true);
            return redirect()->route('vista_previa_ratificacion',compact('id_solicitud'));
        }
        else if($data["valor"] == 2){
            return redirect()->route('todas_ratificaciones');
            //return redirect()->route('audiencias.conciliador');
        }
    }

    public function pagar_ratificacion($id){
        //Revisar todos los pagos
        $pagos = Pagos::where('id_solicitud',$id)->get();

        return view('/ratificaciones/pagos',compact('id','pagos'));
    }

    public function pagoR_ratificacion($id){
        $pagos = Pagos::find($id);
        
        $id_solicitud = $pagos["id_solicitud"];
        Pagos::find($id)
        ->update(['estatus'  => "No pagado"]);

        Turnos::find($id_solicitud)
        ->update(['estatus' => "Incumplimiento"]);

        return redirect()->route('ratificacion_atender');
    }

    public function GeneraExpediente($id,$delegacion){
        $año_actual = date('Y');
    
        if($delegacion == "Morelia"){
            $del = "MOR";
        }
        else if($delegacion == "Uruapan"){
            $del = "URU";
        }
        else if($delegacion == "Zamora"){
            $del = "ZAM";
        }
        else if($delegacion == "Zitácuaro"){
            $del = "ZIT";
        }
        else if($delegacion == "Lázaro Cárdenas"){
            $del = "LZC";
        }
        else if($delegacion == "Sahuayo"){
            $del = "SAH";
        }
        //contar el numero de ceros
        $numeroConCeros = str_pad($id, 5, "0", STR_PAD_LEFT);
        $folio = $del."/RAT"."/".$año_actual."/".$numeroConCeros;
    
        return $folio;
    }

    public function archivar_ratificacion(Request $request){
        $data = $request->all();
        $id_usuario = auth()->user()->id;
        $user = User::find($id_usuario);

        $turno = Turnos::find($data["id"]);
        $expediente = $this->GeneraExpediente($turno["consecutivo"],$turno["delegacion"]);
        Turnos::find($turno["id"])->update(['auxiliar' => $user["id"],'lugar_auxiliar' => $user["name"],'estatus' => 'Archivada','NUE' => $expediente, 'id_conciliador' => $user["id"], 'observaciones' => $data["observaciones"]]);

        return redirect()->route('ratificacion_atender');
    
    }

     public function index_ratificacion(){
        $id = auth()->user()->id;
        $user = User::find($id);

        // Sólo los auxiliares con esta especialidad (App\Support\Especialidades).
        $auxiliares = User::role('Auxiliar')->permission('ratificaciones_crear')
        ->where('delegacion', $user["delegacion"])
        ->get();
        $notificadores = User::whereHas('roles', function ($query) {
            return $query->where('name', '=', 'Notificador');
        })
        ->where('delegacion', $user["delegacion"])
        ->get();
        $conciliadores = User::whereHas('roles', function ($query) {
            return $query->where('name', '=', 'Conciliador');
        })
        ->where('delegacion', $user["delegacion"])
        ->get();

        return view('/ratificaciones/index',compact('auxiliares','conciliadores'));
    }

    /*
    |--------------------------------------------------------------------------
    | RETROCESO DE RATIFICACIONES
    |--------------------------------------------------------------------------
    | Devuelve una ratificación ya concluida al estatus "Confirmado" para que el
    | botón "Concluir" vuelva a habilitarse y pueda recapturarse el convenio.
    | Acceso: Super Usuario, Administrador y Delegado (ver routes/web.php).
    */

    // Prefijos con los que se arma el NUE. Debe coincidir con GeneraExpediente().
    private function prefijosDelegacion(): array
    {
        return [
            'MOR' => 'Morelia',
            'URU' => 'Uruapan',
            'ZAM' => 'Zamora',
            'ZIT' => 'Zitácuaro',
            'LZC' => 'Lázaro Cárdenas',
            'SAH' => 'Sahuayo',
        ];
    }

    public function index_retroceso()
    {
        return view('ratificaciones.index_retroceso');
    }

    /**
     * Nombres de sede que un Delegado puede operar (su sede + sus oficinas
     * de apoyo). Devuelve null para el resto de roles, que no se filtran.
     */
    private function nombresSedesPermitidas($user): ?array
    {
        if (!$user->hasRole('Delegado') && !$user->hasRole('Enlace')) {
            return null;
        }

        $sedePrincipal = Sedes::where('nombre', $user->delegacion)->first();
        if (!$sedePrincipal) {
            return [$user->delegacion];
        }

        return Sedes::where('nombre', $user->delegacion)
            ->orWhere('oficina_apoyo', $sedePrincipal->id)
            ->pluck('nombre')
            ->all();
    }

    public function retroceso_ratificacion_index()
    {
        $delegaciones = $this->prefijosDelegacion();

        if ($nombresPermitidos = $this->nombresSedesPermitidas(auth()->user())) {
            $delegaciones = array_filter($delegaciones, fn($nombre) => in_array($nombre, $nombresPermitidos, true));
        }

        return view('ratificaciones.retroceso', compact('delegaciones'));
    }

    public function buscar_retroceso_ratificacion(Request $request)
    {
        $prefijosDisponibles = $this->prefijosDelegacion();

        if ($nombresPermitidos = $this->nombresSedesPermitidas(auth()->user())) {
            $prefijosDisponibles = array_filter($prefijosDisponibles, fn($nombre) => in_array($nombre, $nombresPermitidos, true));
        }

        $prefijos = array_keys($prefijosDisponibles);

        $request->validate([
            'delegacion'  => 'required|string|in:' . implode(',', $prefijos),
            'anio'        => 'required|integer|min:' . (date('Y') - 5) . '|max:' . date('Y'),
            'consecutivo' => 'required|integer|min:1',
        ], [
            'delegacion.required'  => 'Debe seleccionar la delegación del NUE.',
            'delegacion.in'        => 'La delegación seleccionada no es válida.',
            'anio.required'        => 'Debe seleccionar el año del NUE.',
            'anio.min'             => 'El año seleccionado está fuera del rango permitido.',
            'anio.max'             => 'El año seleccionado está fuera del rango permitido.',
            'consecutivo.required' => 'El consecutivo es obligatorio.',
            'consecutivo.integer'  => 'El consecutivo debe ser un número entero.',
            'consecutivo.min'      => 'El consecutivo debe ser mayor a 0.',
        ]);

        // El NUE se arma igual que en GeneraExpediente(): MOR/RAT/2026/00576
        $nue = $request->delegacion . '/RAT/' . $request->anio . '/'
             . str_pad($request->consecutivo, 5, '0', STR_PAD_LEFT);

        $turnos = Turnos::where('NUE', $nue)->get();

        if ($turnos->isEmpty()) {
            return back()->withErrors("No se encontró ninguna ratificación con el NUE {$nue}.");
        }

        $resultados = $turnos->map(function ($turno) {
            // Se muestra al operador qué se va a borrar antes de que confirme.
            $conceptos   = Concepto::where('id_solicitud', $turno->id)->where('tipo_pago', 'Ratificacion')->count();
            $deducciones = Deducciones::where('id_solicitud', $turno->id)->where('tipo_pago', 'Ratificacion')->count();
            $pagos       = Pagos::where('id_solicitud', $turno->id)->where('tipo_pago', 'Ratificacion')->count();
            $pagados     = Pagos::where('id_solicitud', $turno->id)
                ->where('tipo_pago', 'Ratificacion')
                ->whereIn('estatus', ['Pagado', 'Pagado con pena convencional'])
                ->count();

            return [
                'id'          => $turno->id,
                'NUE'         => $turno->NUE,
                'fecha'       => $turno->fecha,
                'delegacion'  => $turno->delegacion,
                'estatus'     => $turno->estatus,
                'trabajador'  => trim($turno->trabajador . ' ' . $turno->primero_trabajador . ' ' . $turno->segundo_trabajador),
                'empresa'     => trim($turno->empresa . ' ' . $turno->primero_empresa . ' ' . $turno->segundo_empresa),
                'conceptos'   => $conceptos,
                'deducciones' => $deducciones,
                'pagos'       => $pagos,
                'pagados'     => $pagados,
                'retrocedible' => in_array($turno->estatus, ['Concluida', 'Concluida Pagos', 'Incumplimiento']),
                // Hoy es su fecha o hoy se le registró el resultado (App\Support\RetrocesoDelDia).
                'permitido'    => \App\Support\RetrocesoDelDia::permitido(auth()->user(), $turno->fecha, $turno->updated_at),
            ];
        })->toArray();

        return back()
            ->with('message', "Ratificación localizada: {$nue}")
            ->with('resultados_retroceso', $resultados);
    }

    public function aplicar_retroceso_ratificacion($id)
    {
        request()->validate(
            ['motivo' => 'required|string|max:1000'],
            [
                'motivo.required' => 'El motivo del retroceso es obligatorio.',
                'motivo.max'      => 'El motivo no debe exceder 1000 caracteres.',
            ]
        );

        $turno = Turnos::find($id);

        if (!$turno) {
            return back()->withErrors('La ratificación no existe.');
        }

        if (!in_array($turno->estatus, ['Concluida', 'Concluida Pagos', 'Incumplimiento'])) {
            return back()->withErrors(
                "Solo se puede retroceder una ratificación concluida. Estatus actual: {$turno->estatus}."
            );
        }

        // Mismas reglas que la pantalla: sólo su sede y, si no es Super Usuario, sólo lo de hoy.
        if (!\App\Support\RetrocesoDelDia::enSuSede($this->nombresSedesPermitidas(auth()->user()), $turno->delegacion)) {
            return back()->withErrors('Esa ratificación es de otra sede; no puedes retrocederla.');
        }
        if (!\App\Support\RetrocesoDelDia::permitido(auth()->user(), $turno->fecha, $turno->updated_at)) {
            return back()->withErrors(\App\Support\RetrocesoDelDia::AVISO);
        }

        $estatusPrevio = $turno->estatus;

        DB::transaction(function () use ($id, $turno, $estatusPrevio) {
            // Lo borrado y modificado queda en retrocesos / retroceso_detalles.
            $retroceso = RetrocesoRecorder::iniciar('ratificacion', $turno, request('motivo'));

            // IMPORTANTE: el filtro tipo_pago es obligatorio. id_solicitud es una
            // columna polimórfica: con 'Ratificacion' apunta a turnos.id y con
            // 'Audiencia' a seer_general.id. Sin el filtro se borran los registros
            // de la audiencia que comparta el mismo número de id.
            $retroceso->borrar(Pagos::where('id_solicitud', $id)->where('tipo_pago', 'Ratificacion'));
            $retroceso->borrar(Concepto::where('id_solicitud', $id)->where('tipo_pago', 'Ratificacion'));
            $retroceso->borrar(Deducciones::where('id_solicitud', $id)->where('tipo_pago', 'Ratificacion'));

            // El registro de turnos NO se borra: solo se limpian las manifestaciones
            // y se regresa al estatus que habilita el botón "Concluir".
            $retroceso->actualizar($turno, [
                'estatus'                  => 'Confirmado',
                'resolucion_primera'       => null,
                'resolucion_trabajadores'  => null,
                'resolucion_justificacion' => null,
                'resolucion_segunda'       => null,
            ]);

            $retroceso->terminar();

            Log::warning('Retroceso de ratificación aplicado', [
                'retroceso_id'   => $retroceso->id(),
                'turno_id'       => $id,
                'NUE'            => $turno->NUE,
                'estatus_previo' => $estatusPrevio,
                'user_id'        => auth()->id(),
                'user'           => auth()->user()->name ?? null,
            ]);
        });

        return back()->with('success', "Retroceso aplicado al NUE {$turno->NUE}. La ratificación puede capturarse nuevamente.");
    }

    public function busqueda_ratificaciones(Request $request){
        $data = $request->all();
        $bandera_fechas         = 0;
        $bandera_nue            = 0;
        $bandera_curp           = 0;
        $bandera_solicitante    = 0;
        $bandera_citado         = 0;
        $bandera_folio          = 0;
        $bandera_año            = 0;
        $bandera_estatus        = 0;
        $bandera_tipo           = 0;
        $bandera_auxiliar       = 0;
        $bandera_conciliador    = 0;

        //Si existe la fecha de inicio
        if(isset($data["inicio"]) ){
            if(isset($data["final"]) ){
                if($data["inicio"] > $data["final"]){
                    return back()->withErrors('Si seleccionas una fecha de inicio, no debe ser mayor a la fecha final.');
                }
                //Agregar fecha inicio y final
                $bandera_fechas = 1;
            }
            else{
                return back()->withErrors('Si selecciones una fecha de inicio, debes seleccionar fecha final.');
            }
        }else if(isset($data["final"])){
            if(isset($data["inicio"]) ){
                if($data["inicio"] > $data["final"]){
                    return back()->withErrors('Si seleccionas una fecha de inicio, no debe ser mayor a la fecha final.');
                }
                //Agregar fecha inicio y final
                $bandera_fechas = 1;
            }
            else{
                return back()->withErrors('Si selecciones una fecha final, debes seleccionar fecha de inicio.');
            }
        }
        else if(isset($data["nue"])){
            //se va agregar el nue a la busqueda
            $bandera_nue = 1;
        }
        else if(isset($data["curp"])){
            //se va agregar el nue a la busqueda
            $bandera_curp = 1;
        }
        else if(isset($data["solicitante"])){
            //se va agregar el nue a la busqueda
            $bandera_solicitante = 1;
        }
        else if(isset($data["citado"])){
            //se va agregar el nue a la busqueda
            $bandera_citado = 1;
        }
        else if(isset($data["folio"])){
            //se va agregar el nue a la busqueda
            $bandera_folio = 1;
        }
        else if(isset($data["estatus"])){
            //se va agregar el nue a la busqueda
            $bandera_estatus = 1;
        }
        else if(isset($data["tipo"])){
            //se va agregar el nue a la busqueda
            $bandera_tipo = 1;
        }
        else if(isset($data["auxiliar"])){
            //se va agregar el nue a la busqueda
            $bandera_auxiliar = 1;
        }
        else if(isset($data["conciliador"])){
            //se va agregar el nue a la busqueda
            $bandera_conciliador = 1;
        }

        $solicitudes  = Turnos::select("turnos.id","turnos.fecha","turnos.trabajador","turnos.primero_trabajador","turnos.segundo_trabajador",
        "turnos.empresa","turnos.NUE","turnos.estatus");
        if($bandera_fechas == 1){
            $solicitudes = $solicitudes->where("turnos.fecha",">=",$data["inicio"]);
            $solicitudes = $solicitudes->where("turnos.fecha","<=",$data["final"]);
        }
        if($bandera_nue == 1){
            $solicitudes = $solicitudes->where("turnos.NUE",$data["nue"]);
        }
        if($bandera_curp == 1){
            $solicitudes = $solicitudes->where("turnos.trabajador_curp",$data["curp"]);
        }
        if($bandera_solicitante == 1){
            //$solicitudes = $solicitudes->where("turnos.trabajador",'like',$data["solicitante"]);
            $solicitudes = $solicitudes->where(function ($query) use ($data) {
                $query->where('turnos.trabajador', 'like', '%' . $data["solicitante"] . '%')
                      ->orWhere('turnos.primero_trabajador', 'like', '%' . $data["solicitante"] . '%')
                      ->orWhere('turnos.segundo_trabajador', 'like', '%' . $data["solicitante"] . '%');
            });
        }
        if($bandera_citado == 1){
            $solicitudes = $solicitudes->where("turnos.empresa",'like',$data["citado"]);
        }
        if($bandera_folio == 1){
            $solicitudes = $solicitudes->where("turnos.id","=",$data["folio"]);
        }
        if($bandera_estatus == 1){
            $solicitudes = $solicitudes->where("turnos.estatus","=",$data["estatus"]);
        }
        if($bandera_auxiliar == 1){
            $solicitudes = $solicitudes->where("turnos.user_id","=",$data["auxiliar"]);
        }
        if($bandera_conciliador == 1){
            $solicitudes = $solicitudes->where("turnos.id_conciliador","=",$data["conciliador"]);
        }
        $solicitudes = $solicitudes->get();

        return view('/ratificaciones/busqueda',compact('solicitudes'));
    }

    //PDF INCOMPARECENCIA POR PARTE DEL TRABAJADOR
    public function VerPDFIncomTrabajador($id){
        $pagos = Pagos::find($id);

        if($pagos["id_solicitud"] == 0){
            $solicitud = Pagos::find($id);
            $conciliador  = User::join("pago_solicitud","pago_solicitud.id_conciliador","=","users.id");
            $conciliador = $conciliador->where("pago_solicitud.id", "=", $id)
            ->select('users.name')
            ->first();
            $delegacion = $solicitud->delegacion;
            $delegadosEspeciales = [
                    'Zitácuaro'        => 11,
                    'Lázaro Cárdenas'  => 43,
                    'Sahuayo'          => 26,
                ];

            if (array_key_exists($delegacion, $delegadosEspeciales)) {
                $delegado = User::select('id', 'name', 'delegacion')
                    ->find($delegadosEspeciales[$delegacion]);
            } else {
                $delegado = User::where('delegacion', $delegacion)
                    ->whereHas('roles', function ($query) {
                        $query->where('name', 'Delegado');   
                })
                ->select('users.id', 'users.name', 'users.delegacion')
                ->first();
            }
            $html = view('PDF/Cumplimientos/incomparecenciaTrabajador', compact('id', 'solicitud','conciliador','pagos','delegado'))->render();
        }
        else{
            
            $solicitud = Turnos::find($pagos->id_solicitud);
            $pagos = Pagos::find($id);
            
            $conciliador = User::join('turnos', 'turnos.id_conciliador', '=', 'users.id')
            ->where('turnos.id', $solicitud->id)
            ->select('users.name')
            ->first();
            $delegacion = $solicitud->delegacion;
            $delegadosEspeciales = [
                    'Zitácuaro'        => 11,
                    'Lázaro Cárdenas'  => 43,
                    'Sahuayo'          => 26,
                ];

            if (array_key_exists($delegacion, $delegadosEspeciales)) {
                $delegado = User::select('id', 'name', 'delegacion')
                    ->find($delegadosEspeciales[$delegacion]);
            } else {
                $delegado = User::where('delegacion', $delegacion)
                    ->whereHas('roles', function ($query) {
                        $query->where('name', 'Delegado');   
                })
                ->select('users.id', 'users.name', 'users.delegacion')
                ->first();
            }
            $html = view('PDF/incomparecenciaTrabajador', compact('id','solicitud','conciliador','pagos','delegado'))->render();
        }
       
        $pdf = \PDF::loadHTML($html)
            ->setPaper('a4', 'portrait')
            ->setOption('isHtml5ParserEnabled', true)
            ->setOption('isPhpEnabled', true); 

        $nombreArchivo = 'constancia_de_incomparecencia_'  .'.pdf';
        return $pdf->stream($nombreArchivo);                     
    }

    //Valida si existe el abogado en base al folio y muestra el nombre en Ratificaciones
    public function validarFolio($folio)
    {
        try {
            Log::info("Buscando folio: " . $folio);
            $representante = Poder::where('idAbogado', (int)$folio)->first();
    
            if ($representante) {
                $nombre = trim("{$representante->nombres_patronal} {$representante->primer_apellido_patronal} {$representante->segundo_apellido_patronal}");
                Log::info("Folio encontrado: " . $nombre);

                $hoy = \Carbon\Carbon::now()->format('Y-m-d');
                $fechaVigencia = $representante->fechaVigencia;
                $sinVigencia = (!is_null($fechaVigencia) && $fechaVigencia < $hoy);
                $requiereValidacion = ($representante->estatus !== 'Validado');

                $status = 'elegible';
                $message = 'Elegible';
                if ($sinVigencia) {
                    $status = 'sin_vigencia';
                    $message = 'Sin Vigencia';
                } elseif ($requiereValidacion) {
                    $status = 'requiere_validacion';
                    $message = 'Requiere validación';
                }
    
                return response()->json([
                    'success' => true,
                    'nombre'  => $nombre,
                    'nombre_representante' => $representante->nombre_representante ?? '',
                    'primer_apellido_representante' => $representante->primer_apellido_representante ?? '',
                    'segundo_apellido_representante' => $representante->segundo_apellido_representante ?? '',
                    'estatus' => $representante->estatus,
                    'fechaVigencia' => $fechaVigencia,
                    'status' => $status,
                    'message' => $message,
                ]);
            }
            Log::warning("Folio no encontrado: " . $folio);
            return response()->json([
                'success' => false,
                'message' => 'El folio no existe',
            ], 404);
    
        } catch (\Throwable $e) {
            Log::error('Error en validarFolio: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Error interno del servidor',
            ], 500);
        }
    }

    public function VerDocumentosRatificacion($id){
        $documento_general = Turnos::find($id);
        //Documentos del abogado y citados
        $documento_abogado = Poder::find($documento_general["idAbogado"]);
        $documento_subidos = DocumentosSolicitud::where('id_solicitud',$id)->where('tramite','Ratificacion')->get();

       return view('ratificaciones/verDocumentos',compact('documento_general','documento_abogado','documento_subidos'));
    }

    /**
     * Igual que VerDocumentosRatificacion() pero en JSON, para el modal AJAX de ratificaciones_todas.blade.
     * No reemplaza al método de arriba porque otras vistas ya lo usan como página completa (target="_blank").
     */
    public function VerDocumentosRatificacionModal($id)
    {
        $documento_general = Turnos::find($id);
        if (!$documento_general) {
            return response()->json([], 404);
        }

        $documento_abogado = Poder::find($documento_general->idAbogado);
        $documento_subidos = DocumentosSolicitud::where('id_solicitud', $id)
            ->where('tramite', 'Ratificacion')
            ->get();

        $lista = [];

        // Helper para verificar existencia del archivo (con o sin subcarpeta de id) y armar la URL
        $resolverUrl = function ($folder, $subId, $filename, $tipoRoute) {
            if (!$filename || $filename === 'Sin documento') return null;
            $path1 = "{$folder}/{$subId}/{$filename}";
            $path2 = "{$folder}/{$filename}";

            if (Storage::disk('s3')->exists($path1) || Storage::disk('s3')->exists($path2)) {
                return signedDocRoute('documentos.ver', ['tipo' => $tipoRoute, 'id' => $subId, 'archivo' => $filename]);
            }
            return null;
        };

        $lista[] = [
            'nombre' => 'CURP del Trabajador',
            'archivo' => $documento_general->documentoCurp,
            'url' => $resolverUrl('documentos_ratificacion', $id, $documento_general->documentoCurp, 'ratificacion'),
        ];

        $lista[] = [
            'nombre' => 'Identificación del Trabajador',
            'archivo' => $documento_general->documentoidentificacion,
            'url' => $resolverUrl('documentos_ratificacion', $id, $documento_general->documentoidentificacion, 'ratificacion'),
        ];

        if ($documento_abogado) {
            $idAbogado = $documento_abogado->idAbogado;

            $lista[] = [
                'nombre' => 'Identificación de Representante Legal: ' . $documento_abogado->nombres_patronal,
                'archivo' => $documento_abogado->ineDocumento,
                'url' => $resolverUrl('documentos_abogados', $idAbogado, $documento_abogado->ineDocumento, 'poder'),
            ];

            $lista[] = [
                'nombre' => 'Poder de Representante Legal: ' . $documento_abogado->nombres_patronal,
                'archivo' => $documento_abogado->representacionDocumento,
                'url' => $resolverUrl('documentos_abogados', $idAbogado, $documento_abogado->representacionDocumento, 'poder'),
            ];

            $lista[] = [
                'nombre' => 'Cédula de Representante Legal: ' . $documento_abogado->nombres_patronal,
                'archivo' => $documento_abogado->cedulaDocumento,
                'url' => $resolverUrl('documentos_abogados', $idAbogado, $documento_abogado->cedulaDocumento, 'poder'),
            ];

            if (!empty($documento_abogado->anexo_documeto) && $documento_abogado->anexo_documeto !== 'Sin anexo') {
                $lista[] = [
                    'nombre' => 'Anexo de Representante Legal: ' . $documento_abogado->nombres_patronal,
                    'archivo' => $documento_abogado->anexo_documeto,
                    'url' => $resolverUrl('documentos_abogados', $idAbogado, $documento_abogado->anexo_documeto, 'poder'),
                ];
            }
        }

        foreach ($documento_subidos as $doc) {
            $lista[] = [
                'nombre' => $doc->nombre_documento,
                'archivo' => $doc->nombre_documento,
                'url' => signedDocRoute('documento_ratificacion_ver', $doc->id),
            ];
        }

        return response()->json($lista);
    }

    public function ratificacion_confirmadas(){
        $solicitudes = Turnos::where('tipo','Ratificación')
        ->whereIn('estatus', ['Confirmado'])
        ->get();
        return view('/solicitudes/indexauxiliar',compact('solicitudes'));
    }
    
    //Cumplimiento cuando no comparece el trabajador
    public function incomparecencia_rati($id){
        $pagos = Pagos::find($id);
        
        $id_solicitud = $pagos["id_solicitud"];
        Pagos::find($id)->update(['estatus'  => "Incomparecencia trabajador"]);
        Turnos::find($id_solicitud)->update(['estatus' => "Incumplimiento"]); //Revisar si se va a archivar, o q procede ANA

        return redirect()->route('cumplimiento_actual');
        //return redirect()->route('ratificacion_atender'); 
    }

    //Guarda el expediente
    public function guardar_expediente(Request $request){
        $data = $request->all();
        $id = auth()->user()->id;
        $user = User::find($id);

        $audienciaId = $data['audiencia_id']; 
        $solicitud = Turnos::find($audienciaId);

        if ($request->hasFile('documentoExpediente')) {
            $file = $request->file('documentoExpediente');
            //dd($file->getClientOriginalName());
            if ($file->isValid()) {
                //Creamos primero el registro para obtener un ID y así generar un nombre único
                $doc = DocumentosSolicitud::create([
                    'id_solicitud'     => $data['audiencia_id'],
                    'nombre_documento' => '',
                    'tipo_documentos'  => $file->getClientOriginalName(),
                    'tramite'          => 'Ratificacion',
                ]);

                $nombreInput = $data['nombreExpediente'] ?? 'expediente';
                $slugBase = \Illuminate\Support\Str::slug($nombreInput);
                $ext = strtolower($file->getClientOriginalExtension());

                //Nombre único por documento (id de solicitud y id de documento)
                $documentoExpediente = $slugBase . '_Expediente_' . $data['audiencia_id'] . '_' . $doc->id . '.' . $ext;

                Storage::disk('s3')->putFileAs('documentos_ratificacion/' . $audienciaId, $file, $documentoExpediente);

                $doc->update(['nombre_documento' => $documentoExpediente]);

            } else {
                return back()->withErrors(['documentoExpediente' => 'Archivo no válido.']);
            }
        }
        return back()->with('success', 'Expediente cargado correctamente.');
    }

    public function ver_pagos_rati($id){
        $solicitudes = Pagos::join('turnos','turnos.id',"=",'pago_solicitud.id_solicitud')
        ->where('pago_solicitud.id_solicitud',$id)
        ->where('pago_solicitud.tipo_pago','Ratificacion')
        ->select('pago_solicitud.id','pago_solicitud.id_solicitud','turnos.NUE','pago_solicitud.fecha','pago_solicitud.hora','pago_solicitud.monto','pago_solicitud.descripcion','pago_solicitud.observaciones','pago_solicitud.estatus','pago_solicitud.forma_pago')
        ->get(); 
        $solicitudes = $this->calcularMontoCumplimiento($solicitudes);

        $total = $solicitudes->count();
        $estatus = Turnos::where('id', $id)->pluck('estatus')->first();
        $monto_total = Pagos::where('id_solicitud', $id)->where('tipo_pago', 'Ratificacion')->sum('monto');
        $cantidad_pagos = Pagos::where('id_solicitud', $id)->whereIn('estatus', ['Pendiente', 'Incomparecencia trabajador'])->where('tipo_pago', 'Ratificacion')->count();

        return view('/cumplimientos/pagar_ratificacion',compact('solicitudes','total', 'id', 'estatus', 'monto_total','cantidad_pagos'));
    }

    public function vista_previa_ratificacion($id) {
        $idSolicitud = $id;
        $solicitud = Turnos::findOrFail($id);
        $conciliador = User::where('id', $solicitud->id_conciliador)->select('name')->first();
        $representantes = Poder::find($solicitud->idAbogado);

        // OPTIMIZACIÓN: Ya no traemos los 3,000 registros aquí. El modal iniciará vacío o cargará vía AJAX.
        $estados = Estados::select('id', 'nombre')->get();
        $municipios = Municipios::where('estado', 16)->select('id', 'nombre')->get();

        $conceptos   = Concepto::where('id_solicitud', $id)->where('tipo_pago', 'Ratificacion')->get();
        $pagos       = Pagos::where('id_solicitud', $id)->where('tipo_pago', 'Ratificacion')->get();
        $deducciones = Deducciones::where('id_solicitud', $id)->where('tipo_pago', 'Ratificacion')->get();

        $pagoTotal = $conceptos->sum('monto') - $deducciones->sum('monto');

        return view('ratificaciones.vista_previa', compact(
            'idSolicitud', 'representantes', 'conciliador', 'solicitud', 
            'estados', 'municipios', 'conceptos', 'pagos', 'deducciones', 'pagoTotal'
        ));
    }

    // NUEVO MÉTODO: Responde exclusivamente a las búsquedas del modal en tiempo real
    public function buscar_abogados_ajax(Request $request) {
        $buscar = $request->input('search.value'); // Captura lo que el usuario escribe en DataTables
        $start = $request->input('start', 0);
        $length = $request->input('length', 10); // Límite de 10 registros solicitados

        // Consulta base optimizada seleccionando solo columnas necesarias
        $query = Poder::select(
            'idAbogado', 
            'nombres_patronal', 'primer_apellido_patronal', 'segundo_apellido_patronal', 
            'rfc_patronal', 
            'nombre_representante', 'primer_apellido_representante', 'segundo_apellido_representante'
        );

        // Total de registros sin filtrar
        $totalRegistros = $query->count();

        // Aplicar filtros dinámicos si el usuario escribe en la barra de búsqueda
        if (!empty($buscar)) {
            $query->where(function($q) use ($buscar) {
                $q->where('nombres_patronal', 'LIKE', "%{$buscar}%")
                ->orWhere('primer_apellido_patronal', 'LIKE', "%{$buscar}%")
                ->orWhere('rfc_patronal', 'LIKE', "%{$buscar}%")
                ->orWhere('nombre_representante', 'LIKE', "%{$buscar}%")
                ->orWhere('primer_apellido_representante', 'LIKE', "%{$buscar}%");
            });
        }

        // Total de registros que coinciden con la búsqueda
        $registrosFiltrados = $query->count();

        // Paginación estricta desde la Base de Datos (Únicamente trae 10 resultados)
        $abogados = $query->offset($start)->limit($length)->get();

        // Mapear los datos al formato JSON estructurado que requiere DataTables
        $data = [];
        foreach ($abogados as $abogado) {
            $nombrePatronal = "{$abogado->nombres_patronal} {$abogado->primer_apellido_patronal} {$abogado->segundo_apellido_patronal}";
            $nombreRepresentante = "{$abogado->nombre_representante} {$abogado->primer_apellido_representante} {$abogado->segundo_apellido_representante}";
            
            $data[] = [
                $abogado->idAbogado,
                trim($nombrePatronal),
                $abogado->rfc_patronal ?? 'N/A',
                trim($nombreRepresentante),
                '<button class="btn btn-info" onclick="editar_rol();" type="submit" name="abogado" value="'.$abogado->idAbogado.'">Seleccionar</button>'
            ];
        }

        return response()->json([
            "draw" => intval($request->input('draw')),
            "recordsTotal" => $totalRegistros,
            "recordsFiltered" => $registrosFiltrados,
            "data" => $data
        ]);
    }

    public function editar_ratificacion_revisar(Request $request) {
        $data = $request->all();
        $id_solicitud = $data["id"];
        $id_usuario = auth()->user()->id;
        $user = User::find($id_usuario);
        $roles = Role::pluck('name', 'name')->all();
        $userRole = $user->roles->pluck('name')->all();

        $solicitante = Turnos::find($data['id'])->update([
            'trabajador'            => $data["nombre"],
            'primero_trabajador'    => $data["primero"],
            'segundo_trabajador'    => $data["segundo"],
            'trabajador_curp'       => $data["curp"],
        ]);
    
        return redirect()->route('vista_previa_ratificacion', compact('id_solicitud'));
    }

    public function seleccionar_abogado_ratificacion(Request $request){
        $data = $request->all();
        $id_solicitud = $data["solicitud"];

        $turno   = Turnos::find($id_solicitud);
        $abogado = Poder::find($data["abogado"] ?? null);
        if (!$turno || !$abogado) {
            return redirect()->route('vista_previa_ratificacion', compact('id_solicitud'))
                ->withErrors('El folio interno de registro no existe. Por favor, verifica el número.');
        }

        // Lo mismo que al cambiar el folio desde la edición (con su registro en
        // el historial de la ratificación). Antes sólo cambiaba el folio y el
        // nombre: id_historial, la INE, la representación y el contacto se
        // quedaban los del poder anterior.
        HistorialRatificacionRecorder::actualizar($turno, [
            'idAbogado'    => $abogado->idAbogado,
            'id_historial' => HistorialAbogado::ultimoId($abogado->idAbogado),
        ] + $this->datosDelPoder($abogado), 'Cambio de representante legal en la vista previa');

        return redirect()->route('vista_previa_ratificacion',compact('id_solicitud'));
    }

    /**
     * Lo que la ratificación copia del poder al asignárselo, igual que al darla
     * de alta (store_publico): nombre de la empresa, documentos y contacto.
     */
    private function datosDelPoder(Poder $poder): array
    {
        $fisica = $poder->tipo == "Fisica";

        return [
            'empresa'          => $poder->nombres_patronal,
            'primero_empresa'  => $poder->primer_apellido_patronal,
            'segundo_empresa'  => $poder->segundo_apellido_patronal,
            'nombre_empresa'   => $poder->nombres_patronal,
            'ine'              => $poder->ineDocumento,
            'representacion'   => $poder->representacionDocumento,
            'email'            => $fisica ? $poder->email_patronal    : $poder->correo_representante,
            'telefono'         => $fisica ? $poder->telefono_patronal : $poder->numero_representante,
            'curp_solicitante' => $fisica ? $poder->curp_patronal     : $poder->curp_representante,
        ];
    }

    public function concepto_eliminar_pago_ratificacion($id_solicitud){
        Concepto::find($id_solicitud)->delete();
        return back()->with('success', 'Pago Borrado Correctamente.');
    }

    public function concepto_eliminar_deduccion_ratificacion($id_solicitud){
        Deducciones::find($id_solicitud)->delete();
        return back()->with('success', 'Pago Deducción Correctamente.');
    }

    public function pago_eliminar_pago_ratificacion($id_solicitud){
        Pagos::find($id_solicitud)->delete();
        return back()->with('success', 'Pago Borrado Correctamente.');
    }
    
    public function terminar_ratificacion(Request $request){
        $data = $request->all();
        $id_solicitud = $data["id"];
        $monto = 0;
        $fecha_actual = date('y-m-d');
        $id = auth()->user()->id;
        $user = User::find($id);
        $sede = $user->delegacion;

        //Revisar que exista al menos un concepto de pago (ya guardados + nuevos)
        $conceptosExistentes = Concepto::where('id_solicitud', $id_solicitud)->where('tipo_pago', 'Ratificacion')->count();
        $nuevosConceptos = isset($data["tipo_pago"]) ? count($data["tipo_pago"]) : 0;
        if(($conceptosExistentes + $nuevosConceptos) < 1){
            return back()->withErrors('Debes agregar por lo menos un concepto de pago.');
        }

        //Revisar que exista al menos un pago (ya guardados + nuevos)
        $pagosExistentes = Pagos::where('id_solicitud', $id_solicitud)->where('tipo_pago', 'Ratificacion')->count();
        $nuevosPagos = isset($data["dias_pagos"]) ? count($data["dias_pagos"]) : 0;
        if(($pagosExistentes + $nuevosPagos) < 1){
            return back()->withErrors('Debes agregar por lo menos un pago.');
        }

        //Revisar si existe
        if(isset($data["dias_pagos"])){
            $conteo = count($data["dias_pagos"]);
           for($i = 0; $i < $conteo; $i++) {
                $data_pagos = [
                    'id_solicitud'  => $data["id"],
                    'fecha'         => $data["dias_pagos"][$i],
                    'hora'          => $data["hora_pagos"][$i], 
                    'monto'         => $data["monto_pagos"][$i], 
                    'descripcion'   => "Pago Parcial ".$i,
                    'estatus'       => "Pendiente", 
                    'tipo_pago'     => "Ratificacion",
                    'delegacion'    => $sede,
                ];
                $monto = $monto + $data["monto_pagos"][$i];
                Pagos::create($data_pagos);
            }
        }
        //Validar si existe un pago extra
       /* if(isset($data["tipo_pago"])){
            $cont = count($data["monto_pago"]);
            for($i = 0; $i < $cont; $i++) {
                $data_citado = [
                    'id_solicitud'  => $data["id"], 
                    'monto'         => $data["monto_pago"][$i], 
                    'descripcion'   => $data["tipo_pago"][$i],
                    'tipo_pago'     => "Audiencia"
                ];
                Concepto::create($data_citado);
            }
        }*/
        if(isset($data["tipo_pago"])){
            $tiposPago = $data["tipo_pago"];
            $cont = count($data["monto_pago"]);
            $otrasPrestaciones = $data["otra_prestacion"] ?? [];
        
            for($i = 0; $i < $cont; $i++) {
                $descripcion = $tiposPago[$i];
                if ($descripcion === "Otras" && isset($otrasPrestaciones[$i]) && !empty(trim($otrasPrestaciones[$i]))) {
                    $descripcion = trim($otrasPrestaciones[$i]);
                }
                
                $data_citado = [
                    'id_solicitud'  => $data["id"], 
                    'monto'         => $data["monto_pago"][$i], 
                    'descripcion'   => $descripcion,
                    'tipo_pago'     => "Ratificacion",
                ];
                Concepto::create($data_citado);
            }
        }
        //Validar si existe un pago extra
        if(isset($data["descripcion_deduccion"])){
            $cont = count($data["descripcion_deduccion"]);
            for($i = 0; $i < $cont; $i++) {
                $data_deduccion = [
                    'id_solicitud'  => $data["id"], 
                    'monto'         => $data["monto_deduccion"][$i], 
                    'descripcion'   => $data["descripcion_deduccion"][$i],
                    'tipo_pago'     => "Ratificacion"
                ];
                Deducciones::create($data_deduccion);
            }
        }
            
        //Actualizar Audiecia
        $updateTerminar = [
            'resolucion_primera'        =>  $data["primera"],
            'resolucion_justificacion'  =>  $data["justificacion"],
            'resolucion_segunda'        =>  $data["segunda"],
            'vacaciones_dias'           =>  $data["vacaciones"],
            'aguinaldo_dias'            =>  $data["aguinaldo"],
            'otros_dias'                =>  $data["otros"],
            'horario'                   =>  $data["horario"],
            'comida'                    =>  $data["comida"],
        ];

        if (!empty($data["year_ptu"])) {
            $updateTerminar['year_ptu'] = (int) $data["year_ptu"][array_key_first($data["year_ptu"])];
        } elseif (!empty($data["year_ptu_actual"])) {
            $updateTerminar['year_ptu'] = (int) $data["year_ptu_actual"];
        }

        Turnos::find($data["id"])->update($updateTerminar);

        return redirect()->route('todas_ratificaciones');
    }

    //Muestra quien emite el tipo de identificación seleccionado para usar en PDF convenio y acta de audiencia
    private function descripcionIdentificacion($tipo) {
        $descripciones = [
            'Credencial de elector'   => 'Instituto Nacional Electoral',
            'Pasaporte'               => 'Secretaria de Relaciones Exteriores',
            'Cédula profesional'      => 'Autoridad Correspondiente',
            'Licencia de conducir'    => 'Autoridad Correspondiente',
            'Credencial de inapam'    => 'Instituto Nacional de las Personas Adultas Mayores',
            'Cartilla militar'        => 'Secretaria de la Defensa Nacional',
            'Documento migratorio'    => 'Instituto Nacional de Migración',
            'Constancia de identidad' => 'Autoridad Correspondiente',
            'Otro'                    => 'Autoridad Correspondiente',
        ];
    
        return $descripciones[$tipo];
    }

    public function PDFincumplimientoRatificacion($id){
        $pagos = Pagos::find($id);

        if($pagos["id_solicitud"] == 0){
            $solicitud = Pagos::find($id);
            $salario_diario = 0;
            $conciliador  = User::join("pago_solicitud","pago_solicitud.id_conciliador","=","users.id");
            $conciliador = $conciliador->where("pago_solicitud.id", "=", $id)
            ->select('users.name')
            ->first();
            $html = view('PDF/Cumplimientos/Incumplimiento', compact('id', 'solicitud','conciliador','salario_diario','pagos'))->render();
        }
        else{
            $solicitud  = Turnos::where('id',$pagos["id_solicitud"])->first();
            $pagos      = Pagos::find($id);
            //$general    = SeerPerGeneral::find($pagos["id_solicitud"]);
            $salario_diario = $this->calcularSalarioDiario($solicitud->salario, $solicitud->frecuencia);

            $conciliador = User::where('id', $solicitud->id_conciliador)->first();
            $html = view('PDF/Incumplimiento', compact('id', 'solicitud','conciliador','salario_diario','pagos'))->render();
        }
       
        $pdf = \PDF::loadHTML($html)
            ->setPaper('a4', 'portrait')
            ->setOption('isHtml5ParserEnabled', true)
            ->setOption('isPhpEnabled', true); 

        $nombreArchivo = 'constancia_de_incumplimiento_'  .'.pdf';
        return $pdf->stream($nombreArchivo);                  
    }


    //Conveio de PTU cuando el trabajador NO SIGUE laborando
    public function VerPDFConvenioPTU_rat($id){
        $ratificacion = Turnos::find($id);
        $inicialesConcluye = $this->inicialesDeSolicitud($ratificacion);
        $etiquetaIniciales = $this->etiquetaIniciales($ratificacion->delegacion ?? null, $inicialesConcluye);
        $delegacion = $ratificacion->delegacion;
        $delegadosEspeciales = [
                'Zitácuaro'        => 11,
                'Lázaro Cárdenas'  => 43,
                'Sahuayo'          => 26,
            ];

        if (array_key_exists($delegacion, $delegadosEspeciales)) {
            $delegado = User::select('id', 'name', 'delegacion')
                ->find($delegadosEspeciales[$delegacion]);
        } else {
            $delegado = User::where('delegacion', $delegacion)
                ->whereHas('roles', function ($query) {
                    $query->where('name', 'Delegado');   
            })
            ->select('users.id', 'users.name', 'users.delegacion')
            ->first();
        }

        $abogado = Poder::join("turnos", "turnos.idAbogado", "=", "abogados.idAbogado")
           ->where("turnos.id", "=", $id)
           ->select(
           "abogados.*",
           "turnos.tipo_identificacion as tipo_identificacion_turno",
           "turnos.num_identificacion as num_identificacion_turno"
        )
        ->first();
        $pagos = Pagos::where('id_solicitud', $id)->where('tipo_pago', 'Ratificacion')->get();
        $prestaciones = Concepto::where('id_solicitud', $id)->where('tipo_pago', 'Ratificacion')->get();
        $deducciones = Deducciones::where('id_solicitud', $id)->where('tipo_pago', 'Ratificacion')->get();

        $conceptosTexto = [];
        $deduccionesTexto = [];

        foreach ($prestaciones as $concepto) {
            $conceptosTexto[$concepto->id] = $this->convertirNumerosALetras($concepto->monto);
        }

        foreach ($deducciones as $deduccion) {
            $deduccionesTexto[$deduccion->id] = $this->convertirNumerosALetras($deduccion->monto);
        }

        // Neto a pagar y monto de las cláusulas (ver montoConvenio()).
        [$pagoTotal, $montoConvenio] = $this->montoConvenio($prestaciones, $deducciones, $ratificacion->monto);
        $conciliador  = User::join("turnos","turnos.id_conciliador","=","users.id");
        $conciliador = $conciliador->where("turnos.id", "=", $id)
        ->select('users.name')
        ->first();
        
        //Descripción del tipo de identificación para los solicitantes
        $identificacionSolicitante = $ratificacion->tipo_identificacion;
        $descripcionIdentificacionS = $this->descripcionIdentificacion($identificacionSolicitante);

        //Descripción del tipo de identificación para los poderes
        $identificacionPoder = $abogado->tipo_identificacion;
        $descripcionIdentificacionP = $this->descripcionIdentificacion($identificacionPoder);

        $salario_diario = $this->calcularSalarioDiario($ratificacion->salario, $ratificacion->frecuencia);
        $salario_mensual = $salario_diario * 30;
        $diarioTexto = $this->convertirNumerosALetras($salario_diario);
        $mensualTexto = $this->convertirNumerosALetras($salario_mensual);
        $montoTexto = $this->convertirNumerosALetras($montoConvenio);
        
        $pagosDif  = Pagos::join("turnos","turnos.id","=","pago_solicitud.id_solicitud");
        $pagosDif = $pagosDif->where("pago_solicitud.id_solicitud", "=", $id)
        ->where("pago_solicitud.tipo_pago", "=", "Ratificacion")
        ->select(DB::raw('count(pago_solicitud.id_solicitud) as C_pagos'))
        ->first();
        
        $municipio = Municipios::find($ratificacion->municipio_rat);
        $municipioEmpresa = $municipio ? $municipio->nombre : 'No definido';
        $estado = Estados::find($ratificacion->estado_rat);
        $estadoEmpresa = $estado ? $estado->nombre : 'No definido';

        if($ratificacion->year_ptu == NULL){
            $ratificacion->year_ptu = 2025;
        }

        if($ratificacion->fecha_termino){
            $html = view('PDF/convenioPTUNoLaboraRati', compact('id','ratificacion','conciliador','prestaciones','deducciones','deduccionesTexto','pagoTotal','descripcionIdentificacionS','salario_mensual','mensualTexto',
            'descripcionIdentificacionP','abogado','conceptosTexto','municipioEmpresa','estadoEmpresa','montoTexto','pagosDif','pagos','delegado', 'inicialesConcluye','etiquetaIniciales','montoConvenio'))->render();
        } else {
            $html = view('PDF/convenioPTULaboraRati', compact('id','ratificacion','conciliador','prestaciones','deducciones','deduccionesTexto','pagoTotal','descripcionIdentificacionS','salario_mensual','mensualTexto',
            'descripcionIdentificacionP','abogado','conceptosTexto','municipioEmpresa','estadoEmpresa','montoTexto','pagosDif','pagos','delegado', 'inicialesConcluye','etiquetaIniciales','montoConvenio'))->render();
        }

        $pdf = \PDF::loadHTML($html)
            ->setPaper('a4', 'portrait')
            ->setOption('isHtml5ParserEnabled', true)
            ->setOption('isPhpEnabled', true); 

        $nombreArchivo = 'Convenio_PTU_NRati' . $ratificacion->trabajador .'.pdf';
        return $pdf->stream($nombreArchivo);            
    }

    public function vista_previa_citas($id){
        $idSolicitud    = $id;
        $id_usuario     = auth()->user()->id;
        $user           = User::find($id_usuario);           
        $solicitud      = Turnos::find($id);
        if (!$solicitud->puedeEditarse()) {
            return redirect()->route('todas_ratificaciones')
                ->withErrors('Esta ratificación ya fue concluida y solo podía editarse hasta un día después de su conclusión.');
        }
        $sede           = $user->delegacion;
        $representantes = Poder::find($solicitud["idAbogado"]);
        $abogados       = Poder::all();
        $estados        = Estados::all();
        $municipios     = Municipios::where('estado',16)->get();
        $delegaciones   = null;
        $relacionEloquent = 'roles';

        $relacionEloquent = 'roles';

        if($solicitud->delegacion == "Morelia" || $solicitud->delegacion =='Zitácuaro'){
            $delegaciones = ['Morelia', 'Zitácuaro'];
        }else if($solicitud->delegacion == "Uruapan" || $solicitud->delegacion == "Lázaro Cárdenas"){
            $delegaciones = ['Uruapan', 'Lázaro Cárdenas'];
        }else if($solicitud->delegacion == "Zamora" || $solicitud->delegacion =='Sahuayo'){
            $delegaciones = ['Zamora', 'Sahuayo'];
        }

        $conciliadores = User::whereHas($relacionEloquent, function ($query) {
            return $query->where('name', '=', 'Conciliador');
        })
        ->whereIn('delegacion', $delegaciones)
        ->where('estatus', 'Activo')
        ->get();

        if (!is_null($solicitud->id_conciliador) && !$conciliadores->contains('id', $solicitud->id_conciliador)) {
            $conciliadorAsignado = User::find($solicitud->id_conciliador);
            if ($conciliadorAsignado) {
                $conciliadores->push($conciliadorAsignado);
            }
        }

        return view('/ratificaciones/edicionVistaCitas',compact('idSolicitud','representantes','solicitud','abogados','estados','municipios', 'conciliadores'));
    }

    public function guardarEdicion_citas(Request $request){
        $data = $request->all();
        $id_solicitud = $data["id"];
        $id_usuario = auth()->user()->id;
        $user = User::find($id_usuario);
        $roles = Role::pluck('name', 'name')->all();
        $userRole = $user->roles->pluck('name')->all();

        $solicitud = Turnos::find($data['id']);

        if (!$solicitud->puedeEditarse()) {
            return redirect()->route('todas_ratificaciones')
                ->withErrors('Esta ratificación ya fue concluida y solo podía editarse hasta un día después de su conclusión.');
        }

        if (in_array($solicitud->estatus, ['Concluida', 'Concluida Pagos', 'Incumplimiento'])) {
            $request->validate(
                ['conciliador_id' => 'required'],
                ['conciliador_id.required' => 'El conciliador es obligatorio.']
            );
        }

        $request->validate(
            ['motivo_edicion' => 'required|string|max:255'],
            [
                'motivo_edicion.required' => 'El motivo de la edición es obligatorio.',
                'motivo_edicion.max'      => 'El motivo de la edición no debe pasar de 255 caracteres.',
            ]
        );

        //Variables opcionales
        if(isset($data["Aguinaldo"]) && $data["motivo"] == "Pago de prestaciones"){
            $Aguinaldo =  1;
        }
        else{
            $Aguinaldo =  null;
        }
        if(isset($data["Vacaciones"]) && $data["motivo"] == "Pago de prestaciones"){
            $Vacaciones =  1;
        }
        else{
            $Vacaciones = null;
        }
        if(isset($data["PrimaVacacional"]) && $data["motivo"] == "Pago de prestaciones"){
            $PrimaVacacional = 1;
        }
        else{
            $PrimaVacacional = null;
        }
        if(isset($data["PagoPTU"]) && $data["motivo"] == "Pago de prestaciones"){
            $PagoPTU =  1;
        }
        else{
            $PagoPTU = null;
        }
        if(isset($data["Gratificación"]) && $data["motivo"] == "Pago de prestaciones"){
            $Gratificación =  1;
        }
        else{
            $Gratificación = null;
        }
        if(isset($data["PrimaAntigüedad"]) && $data["motivo"] == "Pago de prestaciones"){
            $PrimaAntigüedad =  1;
        }
        else{
            $PrimaAntigüedad = null;
        }
        if(isset($data["Otras"]) && $data["motivo"] == "Pago de prestaciones"){
            $Otras =  1;
        }
        else{
            $Otras =  null;
        }
        if(isset($data["Especifique"]) && $data["motivo"] == "Pago de prestaciones"){
            $Especifique =  $data["Especifique"];
        }
        else{
            $Especifique = null;
        }
        //Obtener el abogado actual y obtener el historial mas reciente 
        $ultimoRegistro = HistorialAbogado::where('id_abogado', $data["folio"])->latest()->first();
        $updateData = [
            'idAbogado'           =>  $data["folio"],
            'primero_trabajador'  =>  $data["primero"],
            'segundo_trabajador'  =>  $data["segundo"],
            'trabajador'          =>  $data["nombre"],
            'edad'                =>  $data["edad"],
            'sexo'                =>  $data["trabajador_sexo"],
            'trabajador_curp'     =>  $data["curp"],
            'tipo_identificacion' =>  $data["tipo_identificacion"],
            'num_identificacion'  =>  $data["num_identificacion"],
            'fecha_inicio'        =>  $data["fecha_inicio"],
            'fecha_termino'       =>  $data["fecha_termino"],
            'categoria'           =>  $data["categoria"],
            'frecuencia'          =>  $data["frecuencia"],
            'salario'             =>  $data["salario"],
            'dias'                =>  $data["dias"],
            'motivo'              =>  $data["motivo"],
            'monto'               =>  $data["monto"],
            'tipo_pago'           =>  $data["tipo_pago"],
            'delegacion'          =>  $data["sede"],
            'fecha'               =>  $data["fecha"],
            'hora'                =>  $data["hora"],
            'hora_fin'            =>  $data["hora"],
            'Aguinaldo'           => $Aguinaldo,
            'Vacaciones'          => $Vacaciones,
            'PrimaVacacional'     => $PrimaVacacional,
            'PagoPTU'             => $PagoPTU,
            'Gratificación'       => $Gratificación,
            'PrimaAntigüedad'     => $PrimaAntigüedad,
            'Otras'               => $Otras,
            'Especifique'         => $Especifique,
            'estado_rat'          => $data["estado_rat"],
            'municipio_rat'       => $data["municipio_rat"],
            'tipo_vialidad'       => $data["tipo_vialidad"],
            'calle'               => $data["vialidad_calle"],
            'colonia'             => $data["colonia"],
            'num_ext'             => $data["N_Ext"],
            'num_int'             => $data["N_Int"],
            'codigo_postal'       => $data["cp"],
            'id_historial'        => $ultimoRegistro->id ?? NULL,
            'id_conciliador'      => $data["conciliador_id"] ?? NULL,
        ];

        // Si cambió el folio, los datos de la empresa y del representante
        // tienen que ser los del nuevo abogado, igual que al dar de alta
        // (store_publico); si no, la ratificación queda con el folio de uno y
        // el nombre y documentos de otro.
        if ((string) $data["folio"] !== (string) $solicitud->idAbogado) {
            $representante = Poder::find($data["folio"]);
            if (!$representante) {
                return back()->withInput()->withErrors('El folio interno de registro no existe. Por favor, verifica el número.');
            }

            $updateData += $this->datosDelPoder($representante);
        }

        if ($request->hasFile('documentoidentificacion')) {
            $nombre_ine = $request->curp . "_IDENTIFICACION_" . time() . ".pdf";
            $request->file('documentoidentificacion')->storeAs('documentos_ratificacion/' . $id_solicitud, $nombre_ine);
            $updateData["documentoidentificacion"] = $nombre_ine;
        }
        if ($request->hasFile('documentoCurp')) {
            $nombre_curp = $request->curp . "_CURP_" . time() . ".pdf";
            $request->file('documentoCurp')->storeAs('documentos_ratificacion/' . $id_solicitud, $nombre_curp);
            $updateData["documentoCurp"] = $nombre_curp;
        }

        if ($request->hasFile('cuantificacion')) {
            $nombre_cuantificacion = $request->curp . "_CUANTIFICACION_" . time() . ".pdf";
            $request->file('cuantificacion')->storeAs('documentos_ratificacion/' . $id_solicitud, $nombre_cuantificacion);
            $updateData["documentoCuanti"] = $nombre_cuantificacion; 
        }
        HistorialRatificacionRecorder::actualizar($solicitud, $updateData, $data['motivo_edicion']);

        return redirect()->route('todas_ratificaciones')->with('success', 'Actualizado correctamente');

    }

    public function create_ratiMultiple(){
        $estados = Estados::all();
        $municipios = Municipios::all();
        return view('citasRatificacion', compact('estados','municipios'));
    }

    public function guardarRatificacion(Request $request)
    {
        $data = $request->all();
        $año_actual = date('Y');
        $fecha_actual = date('Y-m-d');
        $hora_actual =  date("H:i:s");
        $user = 0;
     
        if(isset($data["folio"])){
            request()->validate([
                'folio'             => 'required',
                'primero_trabajador'=> 'required',
                'trabajador'        => 'required',
                'trabajador_edad'   => 'required',
                'trabajador_sexo'   => 'required',
                'trabajador_curp'   => 'required',
                'tipo_identificacion'=> 'required',
                //'documentoidentificacion'=> 'required',
                'fecha_inicio'      => 'required',
                'fecha_termino'     => 'required',
                'categoria'         => 'required',
                'monto'             => 'required',
                'frecuencia'        => 'required',
                'tipo_pago'         => 'required',
                'sede'              => 'required',
                'dias'              => 'required',
                'fecha'             => 'required',
                'hora'              => 'required',
                'motivo'            => 'required',
                'salario'           => 'required',
                'num_identificacion'=> 'required',
            ], $data);
        }
        
        //Buscar la proxima fecha disponible de la sede
        $numero_consecutivo = 0;
        $consecutivo  = Turnos::latest('consecutivo')
        ->where('delegacion',$data["sede"])
        ->where('año',$año_actual)->
        first();
        if(empty($consecutivo)){
            $numero_consecutivo = 1;
        }
        else{
            $numero_consecutivo = $consecutivo["consecutivo"];
            $numero_consecutivo++;
        }


        $representante  = Poder::find($data["folio"]);
        $ultimoRegistro = HistorialAbogado::where('id_abogado', $data["folio"])->latest()->first();

        if(!isset($representante)){
            return back()->with('error', 'El representante legal no existe');
        }
        if($representante["tipo"] == "Fisica"){
            $email  = $representante["email_patronal"];
            $telefono = $representante["telefono_patronal"];
            $curp   = $representante["curp_patronal"];
        }
        else{
            $email  = $representante["correo_representante"];
            $telefono = $representante["numero_representante"];
            $curp   = $representante["curp_representante"];
        }
        $data_insertar= array(
            'consecutivo'       => $numero_consecutivo,    
            'empresa'           => $representante["nombres_patronal"],
            'primero_empresa'   => $representante["primer_apellido_patronal"],
            'segundo_empresa'   => $representante["segundo_apellido_patronal"],
            'nombre_empresa'    => $representante["nombres_patronal"],
            'primero_trabajador'=> $data["primero_trabajador"],
            'segundo_trabajador'=> $data["segundo_trabajador"] ?? null,
            'trabajador'        => $data["trabajador"],
            'edad'              => $data["trabajador_edad"],
            'sexo'              => $data["trabajador_sexo"],
            'trabajador_curp'   => $data["trabajador_curp"],
                //'documentoCurp'     => $data["documentoCurp"],
            'tipo_identificacion'=> $data["tipo_identificacion"],
            'documentoidentificacion'=> "",
            'fecha_inicio'      => $data["fecha_inicio"],
            'fecha_termino'     => $data["fecha_termino"],
            'categoria'         => $data["categoria"],
            'tipo_pago'         => $data["tipo_pago"],
            'monto'             => $data["monto"],
            'frecuencia'        => $data["frecuencia"],
            'dias'              => $data["dias"],
            'auxiliar'          => 0,
            'lugar_auxiliar'    => "Recepción",
            'delegacion'        => $data["sede"],
            'estatus'           => 'Confirmado',
            'exepcion'          => 'No',
            'ine'               => $representante["ineDocumento"],
            'representacion'    => $representante["representacionDocumento"],
            'email'             => $email,
            'telefono'          => $telefono,
            'JLCA'              => "No",
            'motivo'            => $data["motivo"],
            'curp_solicitante'  => $curp,
            'salario'           => $data["salario"],
            //Municipio de ururpan
            'municipio_rat'     => 16102,
            //Datos de representante legal
            'tipo_vialidad'     => $representante["tipo_vialidad_patronal"],
            'calle'             => $representante["vialidad_patronal"],
            'colonia'           => $representante["colonia_patronal"],
            'num_ext'           => $representante["num_ext_patronal"],
            'codigo_postal'     => $representante["cp_patronal"],

            'idAbogado'         => $data["folio"],
            'user_id'           => $user,
            'fecha'             => $data["fecha"],
            'hora'              => $data["hora"],
            'hora_fin'          => $data["hora"],
            'num_identificacion'=> $data["num_identificacion"],
            'estado_rat'        => 16,
            'año'               => $año_actual,
            'id_historial'      => $ultimoRegistro->id ?? NULL,
            'nacionalidad'      => "MEXICANA",
        ); 
        $nombre = $data["trabajador"];
    

        //Variables opcionales
        if(isset($data["Aguinaldo"])){
            $data_insertar["Aguinaldo"] =  1;
        }
        if(isset($data["Vacaciones"])){
            $data_insertar["Vacaciones"] =  1;
        }
        if(isset($data["PrimaVacacional"])){
            $data_insertar["PrimaVacacional"] = 1;
        }
        if(isset($data["PagoPTU"])){
            $data_insertar["PagoPTU"] =  1;
        }
        if(isset($data["Gratificación"])){
            $data_insertar["Gratificación"] =  1;
        }
        if(isset($data["PrimaAntigüedad"])){
            $data_insertar["PrimaAntigüedad"] =  1;
        }
        if(isset($data["Otras"])){
            $data_insertar["Otras"] =  1;
        }
        if(isset($data["Especifique"])){
            $data_insertar["Especifique"] =  $data["Especifique"];
        }
        if(isset($data["cuantificacion"])){
            $data_insertar["cuantificacion"] =  $data["cuantificacion"];
        }
        if(isset($data["tipo_otros"])){
            $data_insertar["tipo_otros"] =  $data["tipo_otros"];
        }

        if(isset($data["N_Int"])){
            $data_insert["num_int"] =  $data["N_Int"];
        }

        /*
        //Documentos si cargaron el folio
        if(isset($data["folio"])){
            if($representante["tipo"] == "Fisica"){
                $nombre_ine             = $representante["nombre_patronal"]."".$representante["primer_apellido_patronal"]."".$representante["segundo_apellido_patronal"]."-".$representante["empresa"]."_IDENTIFICACION.pdf";
            }
            else{
               $nombre_ine             = $representante["nombres_patronal"]."_IDENTIFICACION.pdf";
            }
        }
        
        $trabajador_identificacion  = $data["trabajador_curp"]."_IDENTIFICACION.pdf";
        $path = Storage::disk('s3')->putFileAs(
            'documentos_ratificacion', $request->file('documentoidentificacion'), $trabajador_identificacion
        );
        */
        $data_insertar["ine"]                       = "";
        $data_insertar["representacion"]            = "";   
        $data_insertar["documentoidentificacion"]   = "";  

        if(isset($data["N_Int"])){
            $data_insert["num_int"] =  $data["N_Int"];
        }
        //Se van insetar todos los datos
        Turnos::create($data_insertar);
       
        return back()->with('success', 'Solicitud Capturada Correctamente.'  ); 
    }
    function calcularMontoCumplimiento($pagos) {
        $pagoCumplimiento = $pagos->first(function ($pago) {
            return str_contains($pago->observaciones ?? '', 'Pagado en el cumplimiento');
        });

        if (!$pagoCumplimiento) {
            return $pagos;
        }

        preg_match('/#(\d+)/', $pagoCumplimiento->observaciones, $coincidencia);

        $indiceCumplimiento = isset($coincidencia[1])
            ? (int) $coincidencia[1]
            : null;

        if ($indiceCumplimiento && isset($pagos[$indiceCumplimiento - 1])) {
            $monto_solicitud = $pagos[$indiceCumplimiento - 1]->monto;

            $monto_solicitud += $pagos
                ->filter(function ($solicitud) {
                    return str_contains(
                        $solicitud->observaciones ?? '',
                        'Pagado en el cumplimiento'
                    );
                })
                ->sum('monto');

            $pagos[$indiceCumplimiento - 1]->monto = $monto_solicitud;
        }

        return $pagos;
    }
    public function verDocumentoCita($id)
    {
        $cita = Recepcion::findOrFail($id);
        $fecha = $cita->fecha->format('Y-m-d');
        $hora = $cita->hora->format('H:i');
        $todas_direcciones = [
            'Morelia' => 'BLVD. GARCÍA DE LEÓN NO. 1575, COL. CHAPULTEPEC ORIENTE, C.P. 58260, MORELIA, MICHOACÁN',
            'Zitácuaro' => '5 DE MAYO NTE. 3, CENTRO, C.P. 61500, ZITÁCUARO, MICHOACÁN.',
            'Zamora' => 'JUSTO SIERRA NO. 290, COL. JARDINES DE CATEDRAL, C.P. 59670, ZAMORA DE HIDALGO, MICHOACÁN.',
            'Sahuayo' => 'AV. UNIVERSIDAD SUR NO. 3000, SEGUNDO PISO, EDIFICIO CENTRAL, COL. LOMAS DE UNIVERSIDAD, C.P. 59103, SAHUAYO DE MORELOS, MICHOACÁN.',
            'Uruapan' => 'NUEVO PARICUTÍN NO. 308, COL. SAN RAFAEL, C.P. 60136, URUAPAN, MICHOACÁN.',
            'Lázaro Cárdenas' => 'PARACHO NO. 26, COL. 600 CASAS, C.P. 60950, LÁZARO CÁRDENAS, MICHOACÁN.',
        ];
        $direccion = $todas_direcciones[$cita->delegacion];
        // Se genera la URL absoluta que abrirá el teléfono al escanear
        $urlConfirmacion = route('citas.confirmar', $cita->id);

        // Se crea el QR apuntando a esa URL específica
        $qrCode = QrCode::size(200)->color(94, 119, 122)->generate($urlConfirmacion);
        $html = view('recepcion.acuse_cita', compact('cita', 'qrCode', 'direccion','fecha','hora'))->render();
        
        $pdf = \PDF::loadHTML($html)
            ->setPaper('a4', 'portrait')
            ->setOption('isHtml5ParserEnabled', true)
            ->setOption('isPhpEnabled', true); 

        $nombreArchivo = 'Confirmacion_cita' .'.pdf';
        return $pdf; 

    }
    

}
