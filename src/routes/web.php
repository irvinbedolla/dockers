<?php

use App\Http\Controllers\Apps\PermissionManagementController;
use App\Http\Controllers\Apps\RoleManagementController;
use App\Http\Controllers\Apps\UserManagementController;
use App\Http\Controllers\Auth\SocialiteController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\PerfilController;
use App\Http\Controllers\AgendaCitasController;
use App\Http\Controllers\TurnosHistorialController;
use App\Http\Controllers\ModulosController;
use App\Http\Controllers\HorariosCitasController;
use App\Http\Controllers\EscanerCitasController;
use App\Http\Controllers\NotificacionesController;
use App\Http\Controllers\AtenderNotificacionesController;
use App\Http\Middleware\SinRecepcion;
use App\Http\Middleware\SinNotificador;
use App\Http\Middleware\SinCasosExcepcion;
use App\Http\Middleware\CasosExcepcionAcceso;
use App\Http\Middleware\VeCitasEnLinea;
use App\Http\Middleware\CreaTurnos;
use App\Support\Recepcion;
use App\Http\Controllers\DashboardController;
use Illuminate\Support\Facades\Route;

use App\Http\Controllers\PDFController;
use App\Http\Controllers\InicioController;
use App\Http\Controllers\EstadisticasController;
use App\Http\Controllers\PantallaEsperaController;
use App\Http\Controllers\ReasignarTurnoController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\RolController;
use App\Http\Controllers\UsuarioController;
use App\Http\Controllers\PoderController;
use App\Http\Controllers\CapacitacionController;
use App\Http\Controllers\MiscapacitacionController;
use App\Http\Controllers\ExpedienteController;
use App\Http\Controllers\SeerController;
use App\Http\Controllers\TurnosController;
use App\Http\Controllers\RegistroController;
use App\Http\Controllers\Controller;
use App\Http\Controllers\CitaController;
use App\Http\Controllers\CalendarController;
use App\Http\Controllers\RecepcionController;
use App\Http\Controllers\CitaDireccionController;
use App\Http\Controllers\CorreosController;
use App\Http\Controllers\AdministracionController;
use App\Http\Controllers\ReunionesController;
use App\Http\Controllers\CancelacionCitasController;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use App\Models\SeerPerGeneral;
use App\Http\Controllers\IncidenciasController;
use App\Http\Controllers\IncidenciasBusquedaController;
use App\Http\Controllers\AsistenciaController;
use App\Http\Controllers\RetrocesoHistorialController;
use App\Http\Controllers\BitacoraAdministracionController;
use App\Http\Controllers\HistorialEdicionController;
use App\Http\Controllers\HistorialEdicionRatificacionController;


/*
|--------------------------------------------------------------------------
| Web Públicas
|--------------------------------------------------------------------------
*/

Route::get('/login', function () {
    return redirect('/');
});
Route::get('/',                         [AuthenticatedSessionController::class, 'create'])->name('login');

Route::middleware('guest')->group(function () {
    Route::get('/',                         [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('login',                    [AuthenticatedSessionController::class, 'store'])->name('login.post'); 
});

Route::get('/debug-sesion', function () {
    return response()->json([
        '¿Usuario Autenticado?' => Auth::check() ? 'SÍ' : 'NO',
        'ID de Usuario'         => Auth::id() ?? 'Ninguno',
        'Datos del Usuario'     => Auth::user() ?? 'Ninguno',
        'ID de la Sesión actual'=> Session::getId(),
        'Todos los datos en la sesión' => Session::all(),
    ]);
});


// Solicitudes en Línea e Incio de Flujo Público
Route::get('inicioSolicitud',                       [SeerController::class, 'solicitudesLinea'])->name('solicitudEnLinea');
Route::get('tipoIndustria/{tipo_solicitud}',        [SeerController::class, 'Industrias'])->name('solicitud.industria');
Route::get('registro',                              [SeerController::class, 'RTemportal'])->name('PreRegistro');
Route::post('registro_solicitud',                   [SeerController::class, 'GuardarRTemportal'])->name('guardar_registro_solicitud');
Route::get('/registro_tercer_encuentro',            [SeerController::class, 'registro_tercer_encuentro'])->name('registro_tercer_encuentro');
Route::post('/registro_tercer_encuentro/guardar',   [SeerController::class, 'tercer_encuentro_registro'])->name('tercer_encuentro_registro');
Route::get('GeneraConstancia',                      [SeerController::class, 'genera_constancia']);
Route::post('/avisos',                              [SeerController::class, 'aviso'])->name('aviso');
Route::get('/solicitud-completada',                 [SeerController::class, 'solicitud_completada'])->name('solicitud.completada');

Route::get('/RegistroForo',                         [SeerController::class, 'registro_foro_nacional'])->name('registro_foro_nacional');
Route::post('/ForoNacional/guardar',                [SeerController::class, 'foroNacionalregistro'])->name('foroNacionalregistro');
Route::post('/chat/crear',                          [Controller::class, 'store_chat'])->name('RespuestasChat.store');
Route::get('chat',                                  [Controller::class, 'chats'])->name('chat');
Route::post('/chat/crearUno/',                      [Controller::class, 'storeUno'])->name('RespuestasChat.storeUno');

// Pantallas de Delegación (Acceso General Informativo)
Route::get('/pantallaMorelia',                      [HomeController::class, 'pantallaMorelia']);
Route::get('/pantallaUruapan',                      [HomeController::class, 'pantallaUruapan']);
Route::get('/pantallaZamora',                       [HomeController::class, 'pantallaZamora']);
// Pantallas nuevas de sala de espera (con guion). Las de arriba se retiran con el tiempo.
Route::get('/pantalla-{sede}',                      [PantallaEsperaController::class, 'mostrar'])
    ->where('sede', implode('|', array_keys(\App\Support\PantallaEspera::SEDES)))->name('pantalla.espera');
Route::get('/pantalla-{sede}/datos',                [PantallaEsperaController::class, 'datos'])
    ->where('sede', implode('|', array_keys(\App\Support\PantallaEspera::SEDES)))->name('pantalla.datos')
    ->middleware('throttle:60,1');

// Creación de Poderes y Citas por el Público
Route::get('/poder-crear',                          [PoderController::class, 'registro'])->name('poder-crear');
Route::get('/poder-guardar',                        [PoderController::class, 'show'])->name('poder');
Route::post('/poderes/publico',                     [PoderController::class, 'publico'])->name('poderes.publico');
// Cita en línea. Las vistas y controladores usan los nombres (citas,
// citas_exito, turnos_publico), así que cambiar la dirección no toca nada más.
Route::get('/generar-cita',                         [HomeController::class, 'citas'])->name('citas');
Route::post('/generar-cita',                        [HomeController::class, 'turnos_publico'])->name('turnos_publico');
Route::get('/fuera-de-servicio',                    [HomeController::class, 'fuera_servicio'])->name('citas.fuera_servicio');
Route::get('/generar-cita/exito',                   [HomeController::class, 'citas_exito'])->name('citas_exito');
// Direcciones viejas. Las GET ya circulan en el portal, correos y carteles:
// 301 a la nueva. El POST se conserva para quien tenga el formulario abierto
// justo cuando se despliegue; se puede quitar después.
Route::permanentRedirect('/generarCita',            '/generar-cita');
Route::permanentRedirect('/generarCitaExito',       '/generar-cita');
// Ratificación múltiple (5 o más trabajadores del mismo patrón): solicitud patronal en línea con el Excel (App\Support\RatificacionMultiple).
Route::get('/ratificacion-multiple',                [App\Http\Controllers\RatificacionMultipleController::class, 'formulario'])->name('ratificacion_multiple');
Route::get('/ratificacion-multiple/formato',        [App\Http\Controllers\RatificacionMultipleController::class, 'formato'])->name('ratificacion_multiple.formato');
Route::post('/ratificacion-multiple/revisar',       [App\Http\Controllers\RatificacionMultipleController::class, 'revisar'])->name('ratificacion_multiple.revisar')->middleware('throttle:10,1');
Route::post('/ratificacion-multiple/confirmar',     [App\Http\Controllers\RatificacionMultipleController::class, 'confirmar'])->name('ratificacion_multiple.confirmar')->middleware('throttle:10,1');
Route::get('/ratificacion-multiple/listo',          [App\Http\Controllers\RatificacionMultipleController::class, 'exito'])->name('ratificacion_multiple.exito');
Route::get('/ratificacion-multiple/acuse/{lote}',   [App\Http\Controllers\RatificacionMultipleController::class, 'acuse'])->name('ratificacion_multiple.acuse')
    ->whereNumber('lote')->middleware('signed');
Route::get('/ratificacion-multiple/solicitud/{lote}', [App\Http\Controllers\RatificacionMultipleController::class, 'escrito'])->name('ratificacion_multiple.solicitud')
    ->whereNumber('lote')->middleware('signed');
Route::post('/turnos_guardar',                      [HomeController::class, 'turnos_publico']);
// Formulario de atención del trámite de conciliación (público, con el folio de
// la solicitud; App\Support\AtencionTramite). Con límite de intentos para que
// no se puedan probar folios en masa.
Route::get('/atencion-tramite-conciliacion',        [App\Http\Controllers\AtencionTramiteController::class, 'formulario'])->name('atencion.formulario')
    ->middleware('throttle:40,1');
Route::post('/atencion-tramite-conciliacion',       [App\Http\Controllers\AtencionTramiteController::class, 'guardar'])->name('atencion.guardar')
    ->middleware('throttle:10,1');
Route::get('/atencion-tramite-conciliacion/gracias', [App\Http\Controllers\AtencionTramiteController::class, 'gracias'])->name('atencion.gracias');
Route::get('citas/{origen}',                                 [TurnosController::class, 'create_publico'])->name('create_cita');
Route::post('/citas/store_publico',                 [TurnosController::class, 'store_publico'])->name('turnos.publico');
Route::get('/validar_folio_abogado/{folio}',        [TurnosController::class, 'validarFolio'])->name('validar_folio_abogado');
Route::get('AgendaRatificacion',                    [TurnosController::class, 'create_ratiMultiple'])->name('create_cita-12');
Route::post('/citas/storeRatificacion',             [TurnosController::class, 'guardarRatificacion'])->name('guardarRatificacion');

// Flujo dinámico de Solicitudes (Trabajador / Patronal)
Route::get('Patronal/{tipo_solicitud}',             [SeerController::class, 'patron'])->name('solicitud_patron');
Route::post('guardar_patronal',                     [SeerController::class, 'solicitud_patronal'])->name('parte1Patronal');
Route::get('solicitud_continuar',                   [SeerController::class, 'vista_solicitanteP'])->name('solicitantePatronal.ver');
Route::post('solicitante_patronal',                 [SeerController::class, 'inserta_solicitanteP'])->name('solicitantePatronal');
Route::get('/agrega_citadoP/{id}',                  [SeerController::class, 'vista_citadoPatronal'])->name('agregar_citadoPatronal'); 
Route::post('/agrega_citadoP',                      [SeerController::class, 'guardar_citadoPatronal'])->name('seer.citadosPatronal');
Route::get('tipoIndustriaP/{tipo_solicitud}',       [SeerController::class, 'Industrias_p'])->name('solicitud.industria_p');
Route::get('Trabajador/{tipo_solicitud}',           [SeerController::class, 'trabajador'])->name('solicitud_trabajador');
Route::post('Agregar_solictante',                   [SeerController::class, 'solicitud_parte1'])->name('parte1');
Route::get('solicitud_continuar',                   [SeerController::class, 'vista_parte2'])->name('parte2.ver');
Route::post('solicitud_solicitante',                [SeerController::class, 'solicitud_parte2'])->name('parte2');
Route::get('vista_solicitante/{id}',                [SeerController::class, 'vista_solicitante'])->name('solicitante');
Route::post('/delegacion/{municipioId}',            [SeerController::class, 'DelegacionPorMunicipio']);
Route::get('/solicitudes/limite-diario',            [SeerController::class, 'check_limite_diario'])->name('solicitudes.check_limite_diario');
Route::get('/munSolicitante/{id}',                  [SeerController::class, 'obtenerMunicipio']);
Route::get('/munCitado/{id}',                       [SeerController::class, 'obtenerMunicipio']);
Route::get('/agrega_citado/{id}',                   [SeerController::class, 'vista_citado'])->name('agregar_citado');
Route::post('/agrega_citado',                       [SeerController::class, 'guardar_citado'])->name('seer.citados');
Route::get('/agrega_documento/{id}',                [SeerController::class, 'vista_documentos'])->name('agregar_documentos');

//Constancias
Route::post('GeneraConstancia',         [SeerController::class, 'genera_constancia'])->name('generaConstancia');
Route::post('crear_constancia/',        [SeerController::class, 'crear_constancia'])->name('ValidarConstancia');
Route::get('Asistencia',                [SeerController::class, 'RegistroPrimeraConferencia']);    
Route::post('guardar_asitencia',        [SeerController::class, 'guardar_asistencia_post'])->name('guardar_asistencia');
Route::get('constancia/final',          [SeerController::class, 'enviarConstanciaFinal']); //Genera el envio de la constancia final
Route::get('generaPDFmasivo',           [SeerController::class, 'generaPDFS']);
Route::get('constancia_individual',     [SeerController::class, 'constancia_individual']);
//Rutas Asitencias
Route::get('asistencia/{id}',           [AsistenciaController::class, 'AsistenciaCrear']);
Route::get('QRAsistencia/{id}',         [AsistenciaController::class, 'generarQrUsuario']);
Route::get('asistencia/{id}',           [AsistenciaController::class, 'seer.estadistica_consultar']);
Route::get('asistencia/{id}',           [AsistenciaController::class, 'create_persona_con']);




Route::get('/limpiar-cache', function() {
    \Artisan::call('config:clear');
    \Artisan::call('route:clear');
    \Artisan::call('cache:clear');
    \Artisan::call('view:clear');
    return "¡Caché de Laravel completamente limpia y actualizada!";
});


/*
|--------------------------------------------------------------------------
| Web Login
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'verified'])->group(function () {
    
    Route::get('home',                                  [HomeController::class, 'home'])->name('home');
    Route::get('/home',                                 [DashboardController::class, 'index'])->name('dashboard');
    Route::get('publico',                               [HomeController::class, 'publico'])->name('publico');
    Route::post('/logout',                              [AuthenticatedSessionController::class, 'destroy'])->name('logout');
    // Pantalla de Inicio: deslindada del resto para poder colgarle después
    // datos y notificaciones por rol.
    Route::get('/inicio',                               [InicioController::class, 'index'])->name('inicio');
    // Inicio del conciliador: su siguiente audiencia, su día y lo que sigue (se refresca cada 30 s).
    Route::get('/inicio/conciliador',                   [InicioController::class, 'conciliador'])->name('inicio.conciliador');
    // "Tu año en el CCL": la historia del año alrededor de la foto de perfil. Ver App\Support\ResumenAnual.
    Route::get('/resumen-anual',                        [App\Http\Controllers\ResumenAnualController::class, 'datos'])->name('resumen_anual.datos');
    Route::post('/resumen-anual/visto',                 [App\Http\Controllers\ResumenAnualController::class, 'visto'])->name('resumen_anual.visto')->middleware('throttle:30,1');
    // "Ver como" (sólo Super Usuario, lo revisa el controlador con el usuario real): App\Support\VerComo.
    Route::get('/administracion/ver-como',              [App\Http\Controllers\VerComoController::class, 'index'])->name('ver_como.index');
    Route::post('/administracion/ver-como',             [App\Http\Controllers\VerComoController::class, 'iniciar'])->name('ver_como.iniciar');
    Route::post('/administracion/ver-como/salir',       [App\Http\Controllers\VerComoController::class, 'salir'])->name('ver_como.salir');
    Route::get('/administracion/ver-como/buscar',       [App\Http\Controllers\VerComoController::class, 'buscar'])->name('ver_como.buscar');
    // Flujo nuevo cita → solicitud (fase 1): lo que tiene hoy mi módulo. Lo cuida App\Support\FlujoCita.
    Route::get('/mi-modulo',                            [App\Http\Controllers\MiModuloController::class, 'index'])->name('mi_modulo');
    Route::get('/mi-modulo/datos',                      [App\Http\Controllers\MiModuloController::class, 'datos'])->name('mi_modulo.datos');
    Route::get('/mi-modulo/avisos',                     [App\Http\Controllers\MiModuloController::class, 'avisos'])->name('mi_modulo.avisos');
    Route::post('/mi-modulo/citas/{id}/solicitud',      [App\Http\Controllers\MiModuloController::class, 'prellenar'])->name('mi_modulo.prellenar')->whereNumber('id');
    // Ratificación en atención: formulario de la cita con los datos de su turno (turnos.recepcion_id).
    Route::get('/mi-modulo/citas/{id}/ratificacion',    [App\Http\Controllers\MiModuloController::class, 'ratificacion'])->name('mi_modulo.ratificacion')->whereNumber('id');
    Route::post('/mi-modulo/citas/{id}/ratificacion',   [App\Http\Controllers\MiModuloController::class, 'guardarRatificacion'])->name('mi_modulo.ratificacion.guardar')->whereNumber('id');
    Route::post('/mi-modulo/prellenado/descartar',     [App\Http\Controllers\MiModuloController::class, 'descartar'])->name('mi_modulo.descartar');
    // "Enviar a casos de excepción": borrador del formato 685 Ter ligado a la cita (FormatoExcepcion::enviarDesdeModulo).
    Route::post('/mi-modulo/citas/{id}/excepcion',      [App\Http\Controllers\MiModuloController::class, 'enviarExcepcion'])->name('mi_modulo.excepcion')
        ->whereNumber('id')->middleware('throttle:20,1');
    // "Caso de excepción" → "Retornar al Departamento de Género e Igualdad": la cita pasa a un
    // módulo de excepción en el primer horario libre de hoy (FormatoExcepcion::pasarAlDepartamento).
    Route::post('/mi-modulo/citas/{id}/excepcion/departamento', [App\Http\Controllers\MiModuloController::class, 'excepcionAlDepartamento'])
        ->name('mi_modulo.excepcion.departamento')->whereNumber('id')->middleware('throttle:20,1');
    // Formato 685 Ter en PDF de una cita del módulo que ya está en casos de excepción
    // (el de /excepciones/cita/{id}/formato/pdf, sin abrir la bandeja del departamento).
    Route::get('/mi-modulo/citas/{id}/excepcion/pdf',   [App\Http\Controllers\MiModuloController::class, 'excepcionPdf'])->name('mi_modulo.excepcion.pdf')
        ->whereNumber('id');
    // Fase 4: Llamar / Iniciar atención / Terminar / No se presentó (mueven la pantalla de espera).
    Route::post('/mi-modulo/citas/{id}/{accion}',       [App\Http\Controllers\MiModuloController::class, 'accion'])->name('mi_modulo.accion')
        ->whereNumber('id')->whereIn('accion', App\Http\Controllers\MiModuloController::ACCIONES)->middleware('throttle:60,1');
    // Casos de excepción (art. 685 Ter LFT): bandeja del Departamento de
    // Conciliación, Género e Igualdad (App\Support\CasosExcepcion). Antes
    // estas rutas estaban dos veces y la segunda, sin rol, ganaba.
    Route::middleware(CasosExcepcionAcceso::class)->group(function () {
        Route::get('/excepciones/index',                [App\Http\Controllers\CasosExcepcionController::class, 'index'])->name('excepcion');
        Route::get('/excepciones/solicitudes/{id}',     [App\Http\Controllers\CasosExcepcionController::class, 'verSolicitud'])->name('excepciones.solicitud')->whereNumber('id');
        // "Buscar expedientes": todas las solicitudes, con filtros (JSON para el modal).
        Route::get('/excepciones/expedientes',          [App\Http\Controllers\CasosExcepcionController::class, 'expedientes'])->name('excepciones.expedientes')
            ->middleware('throttle:120,1');
        Route::get('/excepciones/expedientes/{id}',     [App\Http\Controllers\CasosExcepcionController::class, 'expedienteVista'])->name('excepciones.expediente')
            ->whereNumber('id');
        // "No llegó": cierre rápido de una cita (el controlador revisa CasosExcepcion::cierraRapido).
        Route::post('/excepciones/citas/{id}/no-llego',  [App\Http\Controllers\CasosExcepcionController::class, 'noLlego'])->name('excepciones.no_llego')
            ->whereNumber('id')->middleware('throttle:60,1');
        // Formato 685 Ter en PDF (prellenado; lo que falte sale en blanco).
        Route::get('/excepciones/{tipo}/{id}/formato/pdf', [App\Http\Controllers\CasosExcepcionController::class, 'pdf'])->name('excepciones.formato.pdf')
            ->whereIn('tipo', App\Support\FormatoExcepcion::TIPOS_ORIGEN)->whereNumber('id');
        Route::get('/excepciones/{tipo}/{id}/oficio/{institucion}/pdf', [App\Http\Controllers\CasosExcepcionController::class, 'oficioPdf'])->name('excepciones.oficio.pdf')
            ->whereIn('tipo', App\Support\FormatoExcepcion::TIPOS_ORIGEN)->whereNumber('id')->whereIn('institucion', array_keys(App\Support\CasosExcepcion::INSTITUCIONES));
        Route::get('/excepciones/{tipo}/{id}/aceptacion/{institucion}/pdf', [App\Http\Controllers\CasosExcepcionController::class, 'aceptacionPdf'])->name('excepciones.aceptacion.pdf')
            ->whereIn('tipo', App\Support\FormatoExcepcion::TIPOS_ORIGEN)->whereNumber('id')->whereIn('institucion', array_keys(App\Support\CasosExcepcion::INSTITUCIONES));
    });
    Route::middleware(CasosExcepcionAcceso::class.':atender')->group(function () {
        Route::get('/excepciones/atender/{id}',         [App\Http\Controllers\CasosExcepcionController::class, 'atender'])->name('atender_excepcion')->whereNumber('id');
        Route::get('/excepciones/{tipo}/{id}/formato',  [App\Http\Controllers\CasosExcepcionController::class, 'formato'])->name('excepciones.formato')
            ->whereIn('tipo', App\Support\FormatoExcepcion::TIPOS_ORIGEN)->whereNumber('id');
        Route::post('/excepciones/{tipo}/{id}/formato', [App\Http\Controllers\CasosExcepcionController::class, 'guardarFormato'])->name('excepciones.formato.guardar')
            ->whereIn('tipo', App\Support\FormatoExcepcion::TIPOS_ORIGEN)->whereNumber('id');
        // "No es caso de excepción" sin turnar: levantar la solicitud (o retomarla) desde la cita.
        Route::post('/excepciones/citas/{id}/levantar-solicitud', [App\Http\Controllers\CasosExcepcionController::class, 'levantar'])->name('excepciones.levantar')
            ->whereNumber('id');
        Route::post('/excepciones/{tipo}/{id}/oficio/{institucion}', [App\Http\Controllers\CasosExcepcionController::class, 'guardarOficio'])->name('excepciones.oficio.guardar')
            ->whereIn('tipo', App\Support\FormatoExcepcion::TIPOS_ORIGEN)->whereNumber('id')->whereIn('institucion', array_keys(App\Support\CasosExcepcion::INSTITUCIONES));
    });
    // Panel de estadísticas: mapa, gráficas y descarga de reportes.
    Route::get('/estadisticas',                         [EstadisticasController::class, 'index'])->name('estadisticas.index')
        ->middleware('role:Super Usuario|Estadistica|Directivo');
    // Secciones del panel: todo lo de notificaciones (antes, filtro avanzado del historial).
    Route::get('/estadisticas/notificaciones',          [EstadisticasController::class, 'notificaciones'])->name('estadisticas.notificaciones')
        ->middleware('role:Super Usuario|Estadistica|Directivo');
    // Seguimiento de casos: de la cita al pago, por etapas y tiempos (App\Support\EmbudoCasos).
    Route::get('/estadisticas/seguimiento',             [EstadisticasController::class, 'seguimiento'])->name('estadisticas.seguimiento')
        ->middleware('role:Super Usuario|Estadistica|Directivo');
    // Incidencias: retrocesos, cambios de fecha, borrados y marcas, con quién y por qué (App\Support\BitacoraIncidencias).
    Route::get('/estadisticas/incidencias',             [EstadisticasController::class, 'incidencias'])->name('estadisticas.incidencias')
        ->middleware('role:Super Usuario|Estadistica|Directivo');
    Route::get('/estadisticas/incidencias.csv',         [EstadisticasController::class, 'incidenciasCsv'])->name('estadisticas.incidencias.csv')
        ->middleware('role:Super Usuario|Estadistica|Directivo');
    // Turnos y citas de recepción: atendidas, no acudieron, sin cerrar y tiempos (App\Support\EstadisticasTurnos).
    Route::get('/estadisticas/turnos',                  [EstadisticasController::class, 'turnos'])->name('estadisticas.turnos')
        ->middleware('role:Super Usuario|Estadistica|Directivo');
    Route::get('/estadisticas/turnos/descargar',        [EstadisticasController::class, 'turnosDescargar'])->name('estadisticas.turnos.descargar')
        ->middleware('role:Super Usuario|Estadistica|Directivo');
    // Cifras a la medida: periodo, delegación y cifras a elegir; imagen o PDF (App\Support\CifrasMedida).
    Route::get('/estadisticas/cifras',                   [App\Http\Controllers\EstadisticasCifrasController::class, 'index'])->name('estadisticas.cifras')
        ->middleware('role:Super Usuario|Estadistica|Directivo');
    Route::get('/estadisticas/cifras/pdf',               [App\Http\Controllers\EstadisticasCifrasController::class, 'pdf'])->name('estadisticas.cifras.pdf')
        ->middleware('role:Super Usuario|Estadistica|Directivo');
    // Reconocimientos del mes: imagen descargable (App\Support\Reconocimientos).
    Route::get('/estadisticas/reconocimientos',          [EstadisticasController::class, 'reconocimientos'])->name('estadisticas.reconocimientos')
        ->middleware('role:Super Usuario|Estadistica|Directivo');
    // Informe de citas en PowerPoint (App\Support\InformeCitas).
    Route::get('/estadisticas/turnos/presentacion',     [EstadisticasController::class, 'turnosPresentacion'])->name('estadisticas.turnos.presentacion')
        ->middleware('role:Super Usuario|Estadistica|Directivo');
    // Solicitudes por rama industrial y quién reclama sus semanas (App\Support\EstadisticasSolicitudes).
    Route::get('/estadisticas/solicitudes',             [EstadisticasController::class, 'solicitudes'])->name('estadisticas.solicitudes')
        ->middleware('role:Super Usuario|Estadistica|Directivo');
    Route::get('/estadisticas/solicitudes/descargar',   [EstadisticasController::class, 'solicitudesDescargar'])->name('estadisticas.solicitudes.descargar')
        ->middleware('role:Super Usuario|Estadistica|Directivo');
    // Formulario de atención del trámite: resultados, Excel y seguimiento de alertas (App\Support\EstadisticasAtencion).
    Route::get('/estadisticas/atencion',                [App\Http\Controllers\EstadisticasAtencionController::class, 'index'])->name('estadisticas.atencion')
        ->middleware('role:Super Usuario|Estadistica|Directivo');
    Route::get('/estadisticas/atencion/descargar',      [App\Http\Controllers\EstadisticasAtencionController::class, 'descargar'])->name('estadisticas.atencion.descargar')
        ->middleware('role:Super Usuario|Estadistica|Directivo');
    Route::get('/estadisticas/atencion/reporte',        [App\Http\Controllers\EstadisticasAtencionController::class, 'reporte'])->name('estadisticas.atencion.reporte')
        ->middleware('role:Super Usuario|Estadistica|Directivo');
    Route::post('/estadisticas/atencion/{id}/atender',  [App\Http\Controllers\EstadisticasAtencionController::class, 'atender'])->name('estadisticas.atencion.atender')
        ->whereNumber('id')->middleware('role:Super Usuario|Estadistica|Directivo');
    // Reporte estadístico: la presentación "Estadística" calculada con el sistema (App\Support\ReporteEstadistico).
    Route::get('/estadisticas/reporte',                 [App\Http\Controllers\ReporteEstadisticoController::class, 'index'])->name('estadisticas.reporte')
        ->middleware('role:Super Usuario|Estadistica|Directivo');
    Route::get('/estadisticas/reporte/descargar',       [App\Http\Controllers\ReporteEstadisticoController::class, 'descargar'])->name('estadisticas.reporte.descargar')
        ->middleware('role:Super Usuario|Estadistica|Directivo');
    // Datos de referencia: lo que el reporte necesita y no sale del sistema (App\Support\DatosReferencia).
    Route::get('/estadisticas/datos-referencia',        [App\Http\Controllers\ReporteEstadisticoController::class, 'referencia'])->name('datos_referencia.index')
        ->middleware('role:Super Usuario|Estadistica|Directivo');
    Route::put('/estadisticas/datos-referencia/{clave}', [App\Http\Controllers\ReporteEstadisticoController::class, 'guardarReferencia'])->name('datos_referencia.guardar')
        ->where('clave', '[a-z_]+')->middleware('role:Super Usuario|Estadistica|Directivo');
    // Casos de excepción (art. 685 Ter): también los ve Conciliación, Género e Igualdad.
    Route::get('/estadisticas/excepciones',             [EstadisticasController::class, 'excepciones'])->name('estadisticas.excepciones')
        ->middleware(CasosExcepcionAcceso::class.':estadisticas');
    Route::get('/estadisticas/excepciones/motivos.csv', [EstadisticasController::class, 'excepcionesMotivosCsv'])->name('estadisticas.excepciones.motivos')
        ->middleware(CasosExcepcionAcceso::class.':estadisticas');
    // Reporte completo en PDF, Excel o imagen (App\Support\ReporteExcepcion).
    Route::get('/estadisticas/excepciones/descargar',   [EstadisticasController::class, 'excepcionesDescargar'])->name('estadisticas.excepciones.descargar')
        ->middleware(CasosExcepcionAcceso::class.':estadisticas');
    // Los datos (lista de casos) en Excel desde "Descargar reportes" del panel.
    Route::post('/estadisticas/excepciones/datos',      [EstadisticasController::class, 'excepcionesDatos'])->name('estadisticas.excepciones.datos')
        ->middleware(CasosExcepcionAcceso::class.':estadisticas');
    // Panel Común de entrada
    Route::get('/agenda',                               [DashboardController::class, 'index'])->name('agenda');
    // Descarga la agenda del rango visible del calendario, una hoja por
    // conciliador. El alcance lo acota AgendaContexto dentro del controlador.
    Route::get('/agenda/exportar',                      [DashboardController::class, 'exportar'])->name('agenda.exportar')->middleware([SinRecepcion::class, SinNotificador::class, SinCasosExcepcion::class]);

    // Citas en línea de recepción. Es la única fuente de la agenda que ven
    // los tres roles de recepción; las demás les quedan cerradas por
    // SinRecepcion. Los nombres de rol salen de App\Support\Recepcion.
    // Conciliación, Género e Igualdad también entra, sólo a las de excepción.
    Route::get('/agenda/citas-en-linea',                AgendaCitasController::class)->name('agenda.citas_linea')
        ->middleware(VeCitasEnLinea::class);
    // Llegadas hoy: audiencias, ratificaciones y cumplimientos del día. La
    // recepción de audiencias (Morelia 02) marca quién llegó y el conciliador
    // asignado (y el auxiliar que la lleva) recibe el aviso; ellos ven la
    // pantalla sólo para consultar. Ver App\Support\LlegadasHoy.
    Route::middleware('role:'.implode('|', \App\Support\LlegadasHoy::roles()))->group(function () {
        Route::get('/recepcion/llegadas-hoy',            [App\Http\Controllers\LlegadasHoyController::class, 'index'])->name('llegadas.index');
        Route::get('/recepcion/llegadas-hoy/datos',      [App\Http\Controllers\LlegadasHoyController::class, 'datos'])->name('llegadas.datos');
        Route::post('/recepcion/llegadas/{tipo}/{id}',   [App\Http\Controllers\LlegadasHoyController::class, 'marcar'])->name('llegadas.marcar')
            ->whereIn('tipo', array_keys(\App\Support\LlegadasHoy::TIPOS))->whereNumber('id')->middleware('throttle:120,1');
        Route::post('/recepcion/llegadas/{tipo}/{id}/observaciones', [App\Http\Controllers\LlegadasHoyController::class, 'observaciones'])->name('llegadas.observaciones')
            ->whereIn('tipo', array_keys(\App\Support\LlegadasHoy::OBSERVAN))->whereNumber('id')->middleware('throttle:120,1');
        // Poder de la empresa de una ratificación (sólo lectura, sin los archivos).
        Route::get('/recepcion/llegadas/ratificacion/{id}/poder', [App\Http\Controllers\LlegadasHoyController::class, 'poder'])->name('llegadas.poder')->whereNumber('id');
        // Buscador de poderes (sólo lectura): para cerciorarse de quién es quien se presenta.
        Route::get('/recepcion/llegadas/poderes', [App\Http\Controllers\LlegadasHoyController::class, 'buscarPoderes'])->name('llegadas.poderes')->middleware('throttle:120,1');
        Route::get('/recepcion/llegadas/poderes/{folio}', [App\Http\Controllers\LlegadasHoyController::class, 'verPoder'])->name('llegadas.poderes.ver')->whereNumber('folio')->middleware('throttle:120,1');
    });
    Route::permanentRedirect('/recepcion/audiencias-hoy',   '/recepcion/llegadas-hoy');
    Route::get('/llegadas/avisos',                      [App\Http\Controllers\LlegadasHoyController::class, 'avisos'])->name('llegadas.avisos')
        ->middleware('role:Super Usuario|'.implode('|', \App\Support\LlegadasHoy::RECIBEN));

    // Escáner de QR de citas. La cámara sólo se permite en esta pantalla
    // (ver ContentSecurityPolicy). Super Usuario y las tres recepciones.
    Route::middleware(Recepcion::middleware('Super Usuario'))->group(function () {
        Route::get('/recepcion/escanear',            [EscanerCitasController::class, 'index'])->name('recepcion.escaner');
        Route::post('/recepcion/escanear/validar',   [EscanerCitasController::class, 'validar'])->name('recepcion.escaner.validar')
            ->middleware('throttle:90,1');
        // Cita que expiró hoy pero la persona sí está: atenderla de todos modos.
        Route::post('/recepcion/escanear/{id}/tarde', [EscanerCitasController::class, 'atenderTarde'])->name('recepcion.escaner.tarde')
            ->whereNumber('id')->middleware('throttle:30,1');
        // Se validó una cita por error: la cita vuelve a como estaba.
        Route::post('/recepcion/escanear/{id}/deshacer', [EscanerCitasController::class, 'deshacer'])->name('recepcion.escaner.deshacer')
            ->whereNumber('id')->middleware('throttle:30,1');
    });

    // Mi perfil: lo poco que cada quien puede cambiar de su propia cuenta.
    // Sustituye a /cambio-contrasena, que sólo hacía la contraseña.
    Route::get('/perfil',                               [PerfilController::class, 'index'])->name('perfil');
    Route::patch('/perfil/foto',                        [PerfilController::class, 'actualizarFoto'])->name('perfil.foto');
    Route::patch('/perfil/contrasena',                  [PerfilController::class, 'actualizarContrasena'])->name('perfil.contrasena');

    // La URI vieja sigue viva como redirección: está en marcadores y en correos
    // internos, y un 404 manda a la gente a soporte. El nombre 'password_cambiar'
    // se conserva por lo mismo, apuntando ya al perfil.
    Route::redirect('/cambio-contrasena/index', '/perfil')->name('password_cambiar');

    // Correspondencia de la recepción Morelia 01. Por ahora sólo la pantalla
    // de "Próximamente"; Super Usuario entra para revisarla.
    Route::view('/correspondencia', 'correspondencia.index')->name('correspondencia')
        ->middleware('role:Super Usuario|'.Recepcion::MORELIA_01);

    // Calendario Compartido
    Route::get('/calendario',                   [App\Http\Controllers\CalendarController::class, 'index'])->name('calendario.index');
    Route::get('/citas/eventos',                [App\Http\Controllers\CitaController::class, 'citas'])->name('citas.eventos')->middleware([SinRecepcion::class.':citas', SinNotificador::class, SinCasosExcepcion::class]);
    Route::get('/pagos/eventos',                [App\Http\Controllers\CitaController::class, 'pagos'])->name('pagos.eventos')->middleware([SinRecepcion::class.':pagos', SinNotificador::class, SinCasosExcepcion::class]);
    Route::get('/pagos/conciliadores',          [App\Http\Controllers\CitaController::class, 'conciliadores'])->name('conciliador.eventos')->middleware([SinRecepcion::class.':conciliador', SinNotificador::class, SinCasosExcepcion::class]);
    Route::get('/solicitudes/eventos',          [App\Http\Controllers\AudienciasController::class, 'solicitudes'])->name('solicitudes.eventos')->middleware([SinRecepcion::class.':solicitudes', SinNotificador::class, SinCasosExcepcion::class]);
    // Agenda del notificador: sus notificaciones pendientes (App\Support\AgendaNotificador).
    Route::get('/agenda/mis-notificaciones',          App\Http\Controllers\AgendaNotificadorController::class)->name('agenda.mis_notificaciones')
        ->middleware('role:Super Usuario|Notificador');
    Route::get('/audiencias/eventos',           [App\Http\Controllers\AudienciasController::class, 'audiencias'])->name('audiencias.eventos')->middleware([SinRecepcion::class.':audiencias', SinCasosExcepcion::class]);
    Route::get('/ratificaciones/eventos',       [App\Http\Controllers\AudienciasController::class, 'ratificaciones'])->name('ratificaciones.eventos')->middleware([SinRecepcion::class.':ratificaciones', SinNotificador::class, SinCasosExcepcion::class]);
    Route::get('citas/exportar-excel',          [CitaController::class, 'exportarExcel']);
    Route::get('/obtenerBloqueosCalendario',    [AdministracionController::class, 'obtenerBloqueosCalendario'])->name('calendario.bloqueos');
    // Dias inhabiles del rango visible, para pintarlos deshabilitados.
    Route::get('/agenda/dias-inhabiles',        [AdministracionController::class, 'diasInhabilesAgenda'])->name('agenda.inhabiles');


    /*
     |-- SUB-GRUPO DE CONTROL DE ACCESO: SUPER USUARIO / ADMINISTRADORES / DELEGADOS
     |-- (Gestión de Roles, Usuarios y Configuraciones Globales de SiConcilio)
     |*/

    // Fuera del grupo de abajo: Directivo no está en él y, dentro, tendría
    // que cumplir los dos filtros de rol.
    
    Route::middleware(['role:Super Usuario|Administrador|Delegado|Enlace'])->group(function () {
        Route::get('administracion/configuracion', [AdministracionController::class, 'configuracion'])
            ->name('configuracion')
            ->middleware('role:Super Usuario|Administrador|Delegado|Enlace|Directivo');
        // Cancelación/Reagenda de citas. Delegado y Enlace, sólo su sede y su oficina de apoyo.
        Route::middleware(['role:Super Usuario|Delegado|Enlace|Directivo'])->group(function () {
            Route::get('administracion/citas-cancelacion',                 [CancelacionCitasController::class, 'index'])->name('citas_cancelacion.index');
            Route::get('administracion/citas-cancelacion/descargar',       [CancelacionCitasController::class, 'descargar'])->name('citas_cancelacion.descargar');
            Route::post('administracion/citas-cancelacion/{id}/cancelar',  [CancelacionCitasController::class, 'cancelar'])->name('citas_cancelacion.cancelar')->whereNumber('id');
            Route::post('administracion/citas-cancelacion/{id}/reagendar', [CancelacionCitasController::class, 'reagendar'])->name('citas_cancelacion.reagendar')->whereNumber('id');
        });

    // Módulos de atención: catálogo, citas del día por módulo y reasignación.
        Route::middleware('role:Super Usuario')->group(function () {
            // SíMeet — panel de reuniones (videollamadas)
            Route::get('administracion/reuniones',         [ReunionesController::class, 'index'])->name('reuniones.index');
            Route::get('administracion/reuniones/vivo',    [ReunionesController::class, 'vivo'])->name('reuniones.vivo');
            Route::post('administracion/reuniones',        [ReunionesController::class, 'store'])->name('reuniones.crear');
            Route::delete('administracion/reuniones/{id}', [ReunionesController::class, 'baja'])->name('reuniones.baja')->whereNumber('id');

            Route::get('administracion/modulos',                         [ModulosController::class, 'index'])->name('modulos.index');
            Route::post('administracion/modulos',                        [ModulosController::class, 'guardar'])->name('modulos.crear');
            // Tope de citas en línea por IP, correo y teléfono (antes que {modulo}, que la atraparía).
            Route::put('administracion/modulos/limite-citas',            [ModulosController::class, 'limite'])->name('modulos.limite');
            Route::put('administracion/modulos/{modulo}',                [ModulosController::class, 'guardar'])->name('modulos.actualizar');
            Route::put('administracion/modulos/{modulo}/en-linea',       [ModulosController::class, 'enLinea'])->name('modulos.en_linea');
            Route::put('administracion/modulos/{modulo}/reasignacion',   [ModulosController::class, 'reasignacion'])->name('modulos.reasignacion');
            Route::put('administracion/modulos/{modulo}/turnar',         [ModulosController::class, 'turnar'])->name('modulos.turnar');
            // Días bloqueados en el calendario de la persona del módulo (App\Models\BloqueoCita).
            Route::post('administracion/modulos/{modulo}/bloqueos',      [ModulosController::class, 'bloquearDias'])->name('modulos.bloqueos.guardar');
            // Antes de bloquear: citas que ya tiene en ese día u horario y a quién pasarlas (fetch).
            Route::post('administracion/modulos/{modulo}/bloqueos/verificar', [ModulosController::class, 'verificarBloqueo'])->name('modulos.bloqueos.verificar');
            Route::delete('administracion/modulos/{modulo}/bloqueos',    [ModulosController::class, 'quitarBloqueo'])->name('modulos.bloqueos.quitar');
            // Las citas de excepción que se quedaron con el Departamento pasan a los módulos de excepción de la sede.
            Route::post('administracion/modulos/excepcion/pasar',        [ModulosController::class, 'pasarExcepcion'])->name('modulos.pasar_excepcion');
            Route::post('administracion/modulos/citas/{id}/reasignar',   [ModulosController::class, 'reasignar'])->name('modulos.reasignar')->whereNumber('id');
            Route::get('administracion/horarios',                        [HorariosCitasController::class, 'index'])->name('horarios.index');
            Route::put('administracion/horarios',                        [HorariosCitasController::class, 'actualizar'])->name('horarios.actualizar');
            // Conciliadores: en qué sedes atiende cada uno (una presencial y las virtuales), días, horario y sala (App\Support\SedesConciliador).
            Route::get('administracion/conciliadores',                   [App\Http\Controllers\ConciliadoresController::class, 'index'])->name('conciliadores.index');
            Route::get('administracion/conciliadores/traspaso',          [App\Http\Controllers\ConciliadoresController::class, 'traspaso'])->name('conciliadores.traspaso');
            Route::post('administracion/conciliadores/traspaso',         [App\Http\Controllers\ConciliadoresController::class, 'aplicarTraspaso'])->name('conciliadores.traspaso.aplicar');
            Route::get('administracion/conciliadores/{id}',              [App\Http\Controllers\ConciliadoresController::class, 'editar'])->name('conciliadores.editar')->whereNumber('id');
            Route::put('administracion/conciliadores/{id}',              [App\Http\Controllers\ConciliadoresController::class, 'guardar'])->name('conciliadores.guardar')->whereNumber('id');
            Route::delete('administracion/conciliadores/{id}/sedes',     [App\Http\Controllers\ConciliadoresController::class, 'quitar'])->name('conciliadores.quitar')->whereNumber('id');
            // Días bloqueados del conciliador (dias_inhabiles con su user_id, como en Administración → Sedes).
            Route::post('administracion/conciliadores/{id}/bloqueos',    [App\Http\Controllers\ConciliadoresController::class, 'bloquear'])->name('conciliadores.bloqueos.guardar')->whereNumber('id');
            Route::delete('administracion/conciliadores/{id}/bloqueos/{bloqueo}', [App\Http\Controllers\ConciliadoresController::class, 'quitarBloqueo'])->name('conciliadores.bloqueos.quitar')->whereNumber('id')->whereNumber('bloqueo');
            // Inventario de dispositivos: se corrige en la tabla mientras no tenga el check (App\Http\Controllers\InventarioController).
            Route::get('administracion/inventario',                      [App\Http\Controllers\InventarioController::class, 'index'])->name('inventario.index');
            Route::get('administracion/inventario/historial',            [App\Http\Controllers\InventarioController::class, 'historial'])->name('inventario.historial');
            // "Exportar datos": PDF para firma o Excel con las tablas elegidas (dispositivos, consumibles y sus no localizados).
            Route::get('administracion/inventario/exportar',             App\Http\Controllers\InventarioExportarController::class)->name('inventario.exportar');
            Route::post('administracion/inventario',                    [App\Http\Controllers\InventarioController::class, 'guardar'])->name('inventario.guardar');
            Route::put('administracion/inventario/{id}',                 [App\Http\Controllers\InventarioController::class, 'actualizar'])->name('inventario.actualizar')->whereNumber('id');
            Route::patch('administracion/inventario/{id}/verificar',     [App\Http\Controllers\InventarioController::class, 'verificar'])->name('inventario.verificar')->whereNumber('id');
            Route::patch('administracion/inventario/{id}/revision',      [App\Http\Controllers\InventarioController::class, 'revision'])->name('inventario.revision')->whereNumber('id');
            Route::patch('administracion/inventario/{id}/disponible',    [App\Http\Controllers\InventarioController::class, 'disponible'])->name('inventario.disponible')->whereNumber('id');
            Route::patch('administracion/inventario/{id}/sermich',        [App\Http\Controllers\InventarioController::class, 'sermich'])->name('inventario.sermich')->whereNumber('id');
            Route::patch('administracion/inventario/{id}/localizacion', [App\Http\Controllers\InventarioController::class, 'localizacion'])->name('inventario.localizacion')->whereNumber('id');
            Route::patch('administracion/inventario/{id}/baja',          [App\Http\Controllers\InventarioController::class, 'baja'])->name('inventario.baja')->whereNumber('id');
            Route::get('administracion/inventario/{id}/resguardo',       [App\Http\Controllers\InventarioController::class, 'resguardo'])->name('inventario.resguardo')->whereNumber('id');
            // Consumibles: la existencia sólo cambia con entradas, salidas y ajustes (App\Http\Controllers\InventarioConsumiblesController).
            Route::get('administracion/inventario/consumibles',                    [App\Http\Controllers\InventarioConsumiblesController::class, 'index'])->name('inventario.consumibles.index');
            Route::get('administracion/inventario/consumibles/historial',          [App\Http\Controllers\InventarioConsumiblesController::class, 'historial'])->name('inventario.consumibles.historial');
            Route::post('administracion/inventario/consumibles',                   [App\Http\Controllers\InventarioConsumiblesController::class, 'guardar'])->name('inventario.consumibles.guardar');
            Route::put('administracion/inventario/consumibles/{id}',               [App\Http\Controllers\InventarioConsumiblesController::class, 'actualizar'])->name('inventario.consumibles.actualizar')->whereNumber('id');
            Route::patch('administracion/inventario/consumibles/{id}/verificar',   [App\Http\Controllers\InventarioConsumiblesController::class, 'verificar'])->name('inventario.consumibles.verificar')->whereNumber('id');
            Route::patch('administracion/inventario/consumibles/{id}/sermich',     [App\Http\Controllers\InventarioConsumiblesController::class, 'sermich'])->name('inventario.consumibles.sermich')->whereNumber('id');
            Route::patch('administracion/inventario/consumibles/{id}/localizacion', [App\Http\Controllers\InventarioConsumiblesController::class, 'localizacion'])->name('inventario.consumibles.localizacion')->whereNumber('id');
            Route::post('administracion/inventario/consumibles/{id}/movimiento',   [App\Http\Controllers\InventarioConsumiblesController::class, 'movimiento'])->name('inventario.consumibles.movimiento')->whereNumber('id');
        });
        Route::get('administracion/sedes',                  [AdministracionController::class, 'configuracion_sedes'])->name('configuracion_sedes');
        Route::get('administracion/usuarios',               [AdministracionController::class, 'configuracion_usuarios'])->name('configuracion_usuarios');
        Route::get('administracion/retrocesos',             [AdministracionController::class, 'genera_retroceso'])->name('genera_retroceso');       
        Route::post('/generar-retroceso',                   [AdministracionController::class, 'consultar_retroceso'])->name('generar_retroceso'); 
        Route::post('/bloquear_sede',                       [AdministracionController::class, 'bloqueoSede'])->name('bloqueoSede');  //Bloquear días inhabiles para toda la sede
        Route::post('/bloquear_conciliador',                [AdministracionController::class, 'bloqueoConciliador'])->name('bloqueoConciliador'); //bloquear por días u horas a conciliadores
        Route::get('administracion/sedes/{sede}/calendario', [AdministracionController::class, 'calendarioSede'])->name('sede.calendario'); //calendario de bloqueos de una sede
        Route::delete('/bloqueo/{id}',                      [AdministracionController::class, 'eliminarBloqueo'])->name('eliminarBloqueo'); //eliminar fechas bloqueadas(inhabiles)
        Route::post('/bloqueo/{id}/desbloquear-dia',        [AdministracionController::class, 'desbloquearDia'])->name('desbloquearDia')->whereNumber('id'); //quitar un solo día de un bloqueo
        Route::put('/bloqueo/{id}',                         [AdministracionController::class, 'actualizarBloqueo'])->name('actualizarBloqueo'); //editar un bloqueo existente
        Route::get('/administracion/edit/{id}',             [AdministracionController::class, 'edit'])->name('administrador_usuarios_edit');
        Route::patch('/administracion/update/{post}',       [AdministracionController::class, 'update'])->name('usuarios_update');
        Route::delete('/administracion/destroy/{id}',       [AdministracionController::class, 'destroy'])->name('usuarios_destroy');
        Route::patch('/administracion/usuarios/{id}/estatus', [AdministracionController::class, 'cambiarEstatus'])->name('usuarios_estatus'); //activar o desactivar desde el listado
        Route::get('/administracion/borrarCumplimientos',   [AdministracionController::class, 'consular_cumplimientos'])->name('configuracion_borrar_cumpli');
        Route::post('/administracion/borrarCumplimiento',   [AdministracionController::class, 'borrar_cumplimeinto'])->name('borrar_cumplimeinto');
        Route::delete('/administracion/borrar/{id}',        [AdministracionController::class, 'destroy_cumplimientoA'])->name('borrar_cumplimeintoA');
        Route::get('/administracion/cambiarFecha',          [AdministracionController::class, 'cambio_audiencia'])->name('cambio_fecha_audiencia');
        Route::post('/administracion/cambiarFecha/buscar',  [AdministracionController::class, 'fecha_audiencia_buscar'])->name('fecha_audiencia_buscar');
        Route::post('/administracion/cambiarFecha/cambio',   [AdministracionController::class, 'cambiar_fecha'])->name('cambiar_fecha');
        Route::post('/administracion/cambiarFecha/cambioFecha',[AdministracionController::class, 'cambio_fecha'])->name('cambio_fecha');
        Route::get('/administracion/cambiarFechaCumplimiento',         [AdministracionController::class, 'cambio_cumplimiento'])->name('cambio_fecha_cumplimiento');
        Route::post('/administracion/cambiarFechaCumplimiento/buscar', [AdministracionController::class, 'fecha_cumplimiento_buscar'])->name('fecha_cumplimiento_buscar');
        Route::post('/administracion/cambiarFechaCumplimiento/cambio', [AdministracionController::class, 'cambiar_fecha_cumplimiento'])->name('cambiar_fecha_cumplimiento');

        // Historiales de borrado de cumplimientos y cambios de fecha: solo Super Usuario
        Route::get('/administracion/historial/{tipo}',      [BitacoraAdministracionController::class, 'index'])->name('administracion_historial')
            ->where('tipo', 'borrar_cumplimiento|cambio_fecha_audiencia|cambio_fecha_cumplimiento|cancelacion_reagenda_cita')
            ->middleware('role:Super Usuario');

        // Historial de ediciones guardadas desde "Revisar audiencia": solo Super Usuario
        Route::get('/administracion/historial-ediciones',      [HistorialEdicionController::class, 'index'])->name('historial_ediciones')->middleware('role:Super Usuario');
        Route::get('/administracion/historial-ediciones/{id}', [HistorialEdicionController::class, 'show'])->name('historial_ediciones_detalle')->middleware('role:Super Usuario');

        // Citados borrados de una solicitud: solo Super Usuario
        Route::get('/citados-borrados/solicitud/{idSolicitud}', [App\Http\Controllers\CitadosBorradosController::class, 'lista'])->name('citados_borrados.lista')->whereNumber('idSolicitud')->middleware('role:Super Usuario');
    });

    /*
     |-- SUB-GRUPO DE CONTROL DE ACCESO: SUPER USUARIO / ADMINISTRADORES
     |-- (Gestión de Roles, Usuarios y Configuraciones Globales de SiConcilio)
     |*/
    Route::middleware(['role:Super Usuario|Administrador'])->group(function () {
        // Gestión de Estructura RBAC y Usuarios
        Route::name('user-management.')->group(function () {
            Route::resource('/user-management/users', UserManagementController::class);
            Route::resource('/user-management/roles', RoleManagementController::class);
            Route::resource('/user-management/permissions', PermissionManagementController::class);
        });

        Route::get('/usuarios/index',                   [UsuarioController::class, 'index'])->name('usuarios');
        Route::get('/usuarios/create',                  [UsuarioController::class, 'create'])->name('usuarios.create');
        Route::post('/usuarios/store',                  [UsuarioController::class, 'store'])->name('usuarios.store');
        Route::get('/usuarios/edit/{id}',               [UsuarioController::class, 'edit'])->name('usuarios.edit');
        Route::patch('/usuarios/update/{post}',         [UsuarioController::class, 'update'])->name('usuarios.update');
        Route::delete('/usuarios/destroy/{id}',         [UsuarioController::class, 'destroy'])->name('usuarios.destroy');
        Route::patch('/usuarios/{id}/password',         [UsuarioController::class, 'cambiarPassword'])->name('usuarios.password')->whereNumber('id');

        Route::get('/roles/index',                      [RolController::class, 'index'])->name('roles');
        Route::get('/roles/create',                     [RolController::class, 'create'])->name('roles.create');
        Route::post('/roles/guardar',                   [RolController::class, 'store_rol'])->name('roles.store');
        Route::get('/roles/edit/{id}',                  [RolController::class, 'edit'])->name('roles.edit');
        Route::patch('/roles/update/{post}',            [RolController::class, 'update'])->name('roles.update');
        Route::delete('/roles/destroy/{id}',            [RolController::class, 'destroy'])->name('roles.destroy');

        // Módulo de Control de Incidencias y Subidas Masivas Administrativas
        Route::get('/incidencias/index_search',         [IncidenciasBusquedaController::class, 'index'])->name('incidencias.busqueda.index');
        Route::post('/incidencias/marcar',              [IncidenciasBusquedaController::class, 'marcar'])->name('incidencias.busqueda.marcar');
        Route::post('/incidencias/desmarcar',           [IncidenciasBusquedaController::class, 'desmarcar'])->name('incidencias.busqueda.desmarcar');
        Route::get('/subida_doc/index',                 [HomeController::class, 'indexSubida'])->name('subir_doc_masivo');
        Route::post('pagos/import',                     [HomeController::class, 'importPago'])->name('pagos.import');
        Route::post('concepto/import',                  [HomeController::class, 'importConcepto'])->name('concecto.import');
        Route::post('turnos/import',                    [HomeController::class, 'importTurnos'])->name('turnos.import');

        //Direccion General
        Route::get('/DireccionGeneral/index',           [CitaDireccionController::class, 'index'])->name('indexDireccionGeneral');
        Route::get('/DireccionGeneral/create',          [CitaDireccionController::class, 'create'])->name('cita_direccion_crear');
        Route::post('/DireccionGeneral/guardar',        [CitaDireccionController::class, 'cita_direccion_guardar'])->name('cita_direccion_guardar');
        Route::get('/DireccionGeneral/crearQR/{id}',    [CitaDireccionController::class, 'generarQr'])->name('generarQR_cita');
        Route::get('/turnos/estadistica',               [TurnosController::class, 'estadistica'])->name('turno_estadistica');

        //Incidencias
        Route::get('/indidencias/index',                [IncidenciasController::class, 'index_usuario'])->name('crear_inidencia');
        Route::get('/indidencias/crear',                [IncidenciasController::class, 'crear_incidencia'])->name('incidencias_crear');
        Route::post('/indidencias/guardar',             [IncidenciasController::class, 'incidencias_store'])->name('incidencias_store');
        Route::get('/indidencias/atender/{id}',         [IncidenciasController::class, 'incidencia_atender'])->name('incidencia_atender');
        Route::post('/indidencias/update',              [IncidenciasController::class, 'incidencias_update'])->name('incidencias_update');

        //Conciliadores
        Route::get('/conciliador/firmaCitatorios',      [SeerController::class, 'firmaCitatorios_index'])->name('firma_citatorio'); //Citatorios a firmar por los conciliadores
    });

    /*
     |-- SUB-GRUPO DE CONTROL DE ACCESO: CONCILIADORES
     |-- (Audiencias, Convenios, Firmas Jurídicas y Cierres de Expedientes)
     |*/
    Route::middleware(['role:Super Usuario|Conciliador'])->group(function () {
        Route::get('/solicitud/indexA',                 [SeerController::class, 'indexA'])->name('audiencias.conciliador');
        Route::get('/solicitud/iniciar/{id}',           [SeerController::class, 'iniciar_audiencia'])->name('inicioAudiencia');
        // Formato "Comparecencia sin Acreditación de Facultades": se captura y se vuelve a editar desde la audiencia iniciada.
        Route::post('/audiencia/comparecencia-sin-facultades', [App\Http\Controllers\ComparecenciaSinFacultadesController::class, 'guardar'])->name('comparecencia_sf.guardar');
        Route::post('/audiencia/guardar',               [SeerController::class, 'concluir_audiencia_conciliador'])->name('concluir_audiencia_conciliador');
        Route::post('/audiencia/guardarNC',             [SeerController::class, 'concluir_audiencia_noconciliacion'])->name('concluir_audiencia_noconcialiacion');
        Route::get('/solicitud/indexB/{id}',            [SeerController::class, 'audienciaParte3'])->name('audiencias.parte3');
        Route::post('/solicitud/guardar',               [SeerController::class, 'concluir_audiencia'])->name('concluir_audiencia');
        Route::post('/reagendar_audiencia',             [SeerController::class, 'reagendar_audiencia'])->name('reagendar_audiencia');
        Route::post('/reagendar_audiencia_parte3',      [SeerController::class, 'reagendar_audiencia_parte3'])->name('reagendar_audiencia_parte3');
        Route::get('/conciliador/firmaCitatorios',      [SeerController::class, 'firmaCitatorios_index'])->name('firma_citatorio');
        Route::post('/solicitud/archivar_audiencia',    [SeerController::class, 'guardar_audiencia_archivo'])->name('archivar_audiencia');
        Route::post('/solicitud/archivar_audienciaParte3', [SeerController::class, 'guardar_audiencia_archivo_parte3'])->name('archivar_audiencia_parte3');
        Route::get('/seer/convenios',                   [SeerController::class, 'index_convenios'])->name('index_convenios');
        Route::get('/seer/colectivas',                  [SeerController::class, 'index_colectivas'])->name('index_colectivas');
        Route::get('/audiencias_Revisar/{id}/{isAudiencia?}',               [SeerController::class, 'solicitud_audiencia_revisar'])->name('solicitud_audiencia');
        

        //Reportes conciliciador, auxiliares y notificaciones
        Route::get('/indexConciliadores/Reportes',          [SeerController::class, 'indexCAN'])->name('reportes_conciliador');
        Route::post('indexConciliadores/generar',           [SeerController::class, 'generaReporteUsuario'])->name('generaReporteUsuario');

        //Audiencias
            Route::get('/audiencias/index',                                     [SeerController::class, 'audiencia_index'])->name('audiencia_index');
            Route::get('/solicitud/indexA',                                     [SeerController::class, 'indexA'])->name('audiencias.conciliador'); 
            Route::post('/reagendar_audiencia',                                 [SeerController::class, 'reagendar_audiencia'])->name('reagendar_audiencia');
            Route::post('/reagendar_audiencia_parte3',                          [SeerController::class, 'reagendar_audiencia_parte3'])->name('reagendar_audiencia_parte3');          
            Route::post('/auciencia/concluir/',                                 [SeerController::class, 'audiencia_parte2'])->name('audiencia_parte2');
            Route::get('/solicitud/indexB/{id}',                                [SeerController::class, 'audienciaParte3'])->name('audiencias.parte3'); 
            Route::post('/solicitud/guardar',                                   [SeerController::class, 'concluir_audiencia'])->name('concluir_audiencia');
            Route::post('/seleccionar_abogado',                                 [SeerController::class, 'seleccionar_abogado'])->name('seleccionar_abogado');
            Route::post('/seleccionar_representante_patronal',                  [SeerController::class, 'seleccionar_representante_patronal'])->name('seleccionar_representante_patronal');
            Route::post('/guardar_comparecencia_citado',                        [SeerController::class, 'guardar_comparecencia_citado'])->name('guardar_comparecencia_citado');
            Route::post('/incompentencia_audiencia',                            [SeerController::class, 'incopentencia_audiencia'])->name('incopentencia_audiencia');
            Route::post('/desistimiento_audiencia',                             [SeerController::class, 'desistimiento_audiencia'])->name('desistimiento_audiencia');
            Route::get('/audieniecias/complimientos',                           [SeerController::class, 'audiencias_cumplimiento'])->name('audiencias.cumplimiento_legacy')->middleware('especialidad:cumplimientos_consultar');
            Route::post('/audiencia/consulta/solictud',                         [SeerController::class, 'solicitudes_busqueda'])->name('solicitudes_busqueda');
            Route::get('/audiencias/vista_previa/{id_solicitud}',               [SeerController::class, 'vista_previa'])->name('vista_previa');
            Route::get('/audiencias/vista_previa_patronal/{id_solicitud}',      [SeerController::class, 'vista_previa_patronal'])->name('vista_previa_patronal');
            Route::post('/audiencia/guardar-seleccion-convenio',                [SeerController::class, 'guardarSeleccionConvenioSession'])->name('guardar_seleccion_convenio');
            Route::post('/audiencia/guardar-seleccion-acta',                    [SeerController::class, 'guardarSeleccionActaSession'])->name('guardar_seleccion_acta');
            Route::post('/solicitud/editar_audiencia',                          [SeerController::class, 'editar_solicitud_audiencia'])->name('editar_solicitud_audiencia');
            Route::post('/seleccionar_abogado_audiencia',                       [SeerController::class, 'seleccionar_abogado_audiencia'])->name('seleccionar_abogado_audiencia');
            Route::post('/audieencia/guardar_citadoC',                          [SeerController::class, 'insertar_citados_audiencia'])->name('insertar_citados_audiencia');
            Route::post('/audieencia/crear/PF',                                 [SeerController::class, 'insertar_citado_audiencia'])->name('insertar_citado_audiencia');
            Route::post('/solicitudes/actualiza_audiencia',                     [SeerController::class, 'actualiza_citados_audiencia'])->name('actualiza_citados_audiencia');
            Route::delete('/audieniecias/concepto_eliminar_pago/{id_solicitud}',[SeerController::class, 'concepto_eliminar_pago'])->name('concepto_eliminar_pago');
            Route::delete('/audieniecias/pago_eliminar_pago/{id_solicitud}',    [SeerController::class, 'pago_eliminar_pago'])->name('pago_eliminar_pago');
            Route::post('/solicitudes/terminar_audiencia',                      [SeerController::class, 'terminar_audiencia'])->name('terminar_audiencia');
            Route::post('/audiencias/eliminar_item_sesion/{id}',                [SeerController::class, 'eliminar_item_sesion'])->name('eliminar_item_sesion');
            Route::get('/audienicas/cumplimietos/{id}',                         [SeerController::class, 'ver_pagos_audiencia'])->name('audiencia_cumplimientos');
            Route::get('/cumplimientos/detalle/{id}',                           [SeerController::class, 'ver_pago_cumplimiento'])->name('pago_cumplimiento');
            Route::post('/guardar_edicion_audiencia',                           [SeerController::class, 'audiencia_confirmar'])->name('audiencia_confirmar');
            Route::post('/audiencias/pagoA',                                    [SeerController::class, 'pagoA_audiencia'])->name('pagoA_audiencia'); // cumplimiento en audiencias
            Route::post('/representante/quitar',                                [SeerController::class, 'quitarRepresentante'])->name('representante.quitar'); //Eliminar/Quitar representante legal asiganado al iniciar la audiencia
            Route::delete('/audieniecias/deduccion_eliminar_pago/{id_solicitud}',[SeerController::class, 'eliminar_deduccion_audiencia'])->name('eliminar_deduccion_audiencia');
            Route::get('/audiencias/buscar-abogados-ajax',                      [SeerController::class, 'buscar_abogados_audiencia_ajax'])->name('buscar_abogados_audiencia_ajax');
            Route::get('/VerDcocumentos/{id}',                                  [SeerController::class, 'VerDocumentosAudiencia'])->name('VerDocumentosAudiencia')->middleware('signed');
            Route::get('/VerpdfactaAudiencia/{id}',                             [SeerController::class, 'VerPDFAudiencia'])->name('VerPDFAudiencia');
            Route::get('/Verpdfcr/{id}',                                        [SeerController::class, 'VerPDFConvenioRei'])->name('PDFconvenioreinstalacion');
            Route::get('/Verpdfincompetencias/{id}',                            [SeerController::class, 'VerPDFIncompetencia'])->name('PDFincompetencia');
            Route::get('/VerpdfcumplimientoTotal/{id}',                         [SeerController::class, 'VerPDFCumplimientoTotal'])->name('PDFcumplimientoTotal');
            
        //Fin de Audiencias

    });

    // Crear turno en ventanilla y su acuse: los roles de recepción de abajo y
    // también Conciliación, Género e Igualdad (sólo solicitudes y asesorías,
    // Recepcion::tramitesQuePuedeCrear), sin abrirle el resto de turnos.
    Route::middleware(CreaTurnos::class)->group(function () {
        Route::get('/turnos/nuevo',                     [RecepcionController::class, 'nueva_cita'])->name('nueva_cita');
        Route::post('/tuenos/guardar',                  [RecepcionController::class, 'turnos_guardar'])->name('turnos_guardar_nuevo');
        Route::get('/citas/{id}/documento',             [RecepcionController::class, 'verDocumentoCita'])->name('citas.documento');
    });

    /*
     |-- SUB-GRUPO DE CONTROL DE ACCESO: AUXILIARES DE CONCILIACIÓN / RECEPCIÓN
     |-- (Pre-registro presencial, validación inicial y asignación de turnos rápidos)
     |*/
    // Todos los turnos con filtro por día, sede, tipo, origen y estatus. Los
    // mismos roles de recepción que antes (con turnos_ver), Directivo, que sólo
    // consulta y descarga la agenda, y Delegado si se le da turnos_ver (su región).
    Route::get('/turnos/todos', TurnosHistorialController::class)->name('turnos.todos')
        ->middleware([Recepcion::middleware('Super Usuario', 'Auxiliar', 'Recepción General', 'Turnos', 'Recepción Morelia 1', 'Recepción Morelia 2', 'Directivo', 'Delegado'), 'role_or_permission:Directivo|turnos_ver']);
    // Ocupación de la agenda de turnos contra el cupo de Horarios de citas (App\Support\OcupacionTurnos).
    Route::get('/turnos/ocupacion', App\Http\Controllers\TurnosOcupacionController::class)->name('turnos.ocupacion')
        ->middleware('role:'.implode('|', [...App\Support\AgendaTurnos::ROLES, 'Delegado']));
    // Descargar la agenda de un día o una semana en Excel, PDF o imagen (App\Support\AgendaTurnos).
    Route::get('/turnos/agenda/descargar', App\Http\Controllers\TurnosAgendaController::class)->name('turnos.agenda.descargar')
        ->middleware('role:'.implode('|', [...App\Support\AgendaTurnos::ROLES, 'Delegado']));

    // Los roles de recepción se suman desde App\Support\Recepcion: un nombre
    // con acento mal escrito aquí no truena, sólo deja fuera a la persona.
    Route::middleware([Recepcion::middleware('Super Usuario', 'Auxiliar', 'Recepción General', 'Turnos', 'Recepción Morelia 1', 'Recepción Morelia 2')])->group(function () {
        Route::get('/turnos/index',                                         [RecepcionController::class, 'index_turnos'])->name('turnos');
        Route::get('/turnos/misturnos',                                     [RecepcionController::class, 'misturnos'])->name('misturnos');
        
        Route::get('/solicitudes/pedientes',                                [SeerController::class, 'solicitudes_pendientes'])->name('solicitudes_pendientes');
        Route::get('/solicitudes_revisar/{id}',                             [SeerController::class, 'solicitudes_pendientes_revisar'])->name('solicitud_revisar');
        Route::post('/confirmar_solicitudes',                               [SeerController::class, 'solicitud_confirmar'])->name('confirmar_solicitud');
        Route::post('/solicitudes/guardar',                                 [SeerController::class, 'guardar_rechazo'])->name('rechazar_solicitud');

        //Recepcion
        Route::get('/turnos/create',             [RecepcionController::class, 'create'])->name('turnos.create');
        Route::post('/turnos/store',             [RecepcionController::class, 'store_turnos'])->name('turnos.store');
        Route::get('/turnos/turnos',             [RecepcionController::class, 'turnos'])->name('turnos.listado');
        Route::post('/turnos/{id}/reasignar',    ReasignarTurnoController::class)->name('turnos.reasignar')->whereNumber('id')->middleware('permission:turnos_asignar');
        Route::get('/turnos/activo/{id}',        [RecepcionController::class, 'activo'])->name('turnos.activo');
        Route::get('/turnos/noactivo/{id}',      [RecepcionController::class, 'noactivo'])->name('turnos.noactivo');
        Route::get('/turnos/cambiar/{id}',       [RecepcionController::class, 'cambiar'])->name('cambiar');
        Route::get('/turnos/terminadoR/{id}',    [RecepcionController::class, 'terminado_confirmar'])->name('turnos.terminado_revisar');
        Route::get('/turnos/cambio/{id}',        [RecepcionController::class, 'cambio'])->name('turnos.cambioexcepcion');
        Route::get('/turnos/terminado/{id}',     [RecepcionController::class, 'terminado'])->name('turnos.terminado');
        Route::post('/turnos/edit',              [RecepcionController::class, 'edit'])->name('turnos.edit');
        Route::get('/turnos/tarjeta',            [RecepcionController::class, 'index_tarjeta'])->name('tarjeta_informativa');
        Route::get('/tarjeta/llenar/{id}',       [RecepcionController::class, 'tarjeta_crear'])->name('llenar_tarjeta');
        Route::post('/tarjeta/guardar',          [RecepcionController::class, 'guardar'])->name('agregar_tarjeta');
        Route::get('/tarjetas/index',            [RecepcionController::class, 'reporte_excepcion'])->name('reporte_excepcion');
        Route::post('reportes/excepcion',        [RecepcionController::class, 'reportePDF'])->name('turnos_excepcion');
        Route::get('/audiencias_Revisar/{id}/{isAudiencia?}',               [SeerController::class, 'solicitud_audiencia_revisar'])->name('solicitud_audiencia');
        Route::get('/citas/{id}/confirmar',         [RecepcionController::class, 'confirmarAsistencia'])->name('citas.confirmar')->middleware('auth');

    });

    // Tablero de notificadores (SíNotifico, Módulo 5): sólo quien supervisa; el control está en el controlador.
    Route::get('/notificaciones/tablero', App\Http\Controllers\TableroNotificadoresController::class)->name('notificaciones.tablero');

    // Rutas de los notificadores (SíNotifico, Módulo 4): las ve y aprueba quien supervisa
    // notificadores (permisos sinotifico_supervisar_*); el control está en el controlador.
    Route::controller(App\Http\Controllers\RutasNotificadoresController::class)->prefix('notificaciones/rutas')->name('rutas.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/historial', 'historial')->name('historial');
        Route::put('/domicilios/{domicilio}', 'ubicar')->whereNumber('domicilio')->name('ubicar');
        Route::get('/{notificador}/{fecha}', 'editor')->whereNumber('notificador')->name('editor');
        Route::post('/{notificador}/{fecha}/generar', 'generar')->whereNumber('notificador')->name('generar');
        Route::put('/{notificador}/{fecha}/paradas', 'guardar')->whereNumber('notificador')->name('guardar');
        Route::post('/{notificador}/{fecha}/ordenar', 'ordenar')->whereNumber('notificador')->name('ordenar');
        Route::post('/{notificador}/{fecha}/aprobar', 'aprobar')->whereNumber('notificador')->name('aprobar');
    });

    /*
     |-- SUB-GRUPO DE CONTROL DE ACCESO: NOTIFICADORES / ENLACES JURÍDICOS
     |-- (Estatus de entrega de citatorios, instructivos y levantamiento de razones de notificación)
     |*/
    Route::middleware(['role:Super Usuario|Notificador|Enlace|Estadistica|Directivo'])->group(function () {
        // Rediseño del apartado: NotificacionesController (los nombres de ruta no cambian).
        Route::get('/notificaciones/index',                 [NotificacionesController::class, 'porNotificar'])->name('notificaciones');
        Route::post('/notificaciones/asignar-lote',         [NotificacionesController::class, 'asignarLote'])->name('notificaciones.asignar_lote')
            ->middleware('permission:por_notificar_asignar');
        Route::get('/notificaciones/busqueda',              [NotificacionesController::class, 'historial'])->name('notificaciones_consultar_busqueda')->middleware(SinNotificador::class);
        Route::get('/notificaciones/detalles/{id}',         [SeerController::class, 'seer_detalles'])->name('seer_detalles');
        // El notificador atiende por expediente: elige citados y registra la diligencia (AtenderNotificacionesController).
        Route::get('/notificaciones/por-atender',           [AtenderNotificacionesController::class, 'porAtender'])->name('notificaciones.por_atender');
        Route::get('/notificaciones/atender',               [AtenderNotificacionesController::class, 'formulario'])->name('notificaciones.atender');
        Route::post('/notificaciones/atender/vista-previa', [AtenderNotificacionesController::class, 'vistaPrevia'])->name('notificaciones.atender.vista_previa');
        Route::get('/seer/estatus/{id}',                    [AtenderNotificacionesController::class, 'citado'])->name('seer.notificador')->whereNumber('id');
        Route::post('/seer/updateNotificador',              [AtenderNotificacionesController::class, 'guardar'])->name('seer.cambioEstatus');
        Route::get('/notificador/mihistorial',              [NotificacionesController::class, 'misNotificaciones'])->name('Historial_Notificacador');
        Route::get('/notificaciones/home',                  [NotificacionesController::class, 'inicio'])->name('index_notificaciones');
        // Exhortos: registro y si ya se contestaron. Quienes pueden asignar notificaciones, menos
        // los notificadores (App\Http\Controllers\ExhortosController).
        Route::middleware(['permission:por_notificar_asignar', SinNotificador::class])->group(function () {
            Route::get('/notificaciones/exhortos',                       [App\Http\Controllers\ExhortosController::class, 'index'])->name('exhortos.index');
            Route::get('/notificaciones/exhortos/expediente',            [App\Http\Controllers\ExhortosController::class, 'expediente'])->name('exhortos.expediente');
            Route::post('/notificaciones/exhortos',                      [App\Http\Controllers\ExhortosController::class, 'guardar'])->name('exhortos.crear');
            Route::put('/notificaciones/exhortos/{exhorto}',             [App\Http\Controllers\ExhortosController::class, 'guardar'])->name('exhortos.actualizar')->whereNumber('exhorto');
            Route::put('/notificaciones/exhortos/{exhorto}/contestado',  [App\Http\Controllers\ExhortosController::class, 'contestado'])->name('exhortos.contestado')->whereNumber('exhorto');
            Route::delete('/notificaciones/exhortos/{exhorto}',          [App\Http\Controllers\ExhortosController::class, 'borrar'])->name('exhortos.borrar')->whereNumber('exhorto');
        });
        // Quien escribe /notificaciones a mano llega al inicio del apartado en vez de a un 404.
        Route::redirect('/notificaciones',                  '/notificaciones/home');
        //Enlace
        Route::get('/notificaciones/consultar/{id}',        [SeerController::class, 'mostrar_citados']);
        Route::post('/notificaciones/editar',               [SeerController::class, 'editar_citados'])->name('editar_citado_enlace');   
        Route::get('/notificaciones/consultar_citado/{id}', [SeerController::class, 'mostrar_citadoC'])->name('consultar_citado');
        Route::get('/notificaciones/historial',             [NotificacionesController::class, 'historial'])->name('notificaciones_consultar')->middleware(SinNotificador::class);
        Route::post('notificaciones/actualizar',            [SeerController::class, 'editar_citados'])->name('actualizar_enlace'); 
        Route::post('/seer/store_enlace/{id}',              [SeerController::class, 'store_enlace'])->name('seer.store_enlace');
        Route::post('/notificaciones/asignar_notificador',  [SeerController::class, 'asignar_notificador_busqueda'])->name('asignar_notificador_busqueda')->middleware('role:Enlace|Super Usuario');
        Route::post('/notificacion/editar',                 [SeerController::class, 'mostrar_citado'])->name('editar_citado_historial')->middleware(SinNotificador::class);
        Route::post('notificaciones/actualizarH',           [SeerController::class, 'editar_citados_historial'])->name('actualizar_enlace_hitorial')->middleware(SinNotificador::class);  
    });

    /*
     |-- RETROCESOS (acciones destructivas: solo mandos)
     |*/
    Route::middleware(['role:Super Usuario|Administrador|Delegado|Enlace'])->group(function () {
        Route::get('/ratificaciones/retrocesos',             [TurnosController::class, 'index_retroceso'])->name('index_retroceso');

        Route::get('/ratificaciones/retroceso',             [TurnosController::class, 'retroceso_ratificacion_index'])->name('retroceso_ratificacion');
        Route::post('/ratificaciones/retroceso/buscar',     [TurnosController::class, 'buscar_retroceso_ratificacion'])->name('retroceso_ratificacion_buscar');
        Route::post('/ratificaciones/retroceso/{id}',       [TurnosController::class, 'aplicar_retroceso_ratificacion'])->name('retroceso_ratificacion_aplicar');

        Route::get('/audiencias/retroceso',                 [SeerController::class, 'retroceso_audiencia_index'])->name('retroceso_audiencia');
        Route::post('/audiencias/retroceso/buscar',         [SeerController::class, 'buscar_retroceso_audiencia'])->name('retroceso_audiencia_buscar');
        Route::post('/audiencias/retroceso/{id}',           [SeerController::class, 'aplicar_retroceso_audiencia'])->name('retroceso_audiencia_aplicar');

        Route::get('/solicitudes/retroceso',                [SeerController::class, 'retroceso_solicitud_index'])->name('retroceso_solicitud');
        Route::post('/solicitudes/retroceso/buscar',        [SeerController::class, 'buscar_retroceso_solicitud'])->name('retroceso_solicitud_buscar');
        Route::post('/solicitudes/retroceso/{id}',          [SeerController::class, 'aplicar_retroceso_solicitud'])->name('retroceso_solicitud_aplicar');

        // Historial de retrocesos: solo Super Usuario
        Route::get('/retrocesos/historial',                 [RetrocesoHistorialController::class, 'index'])->name('retrocesos_historial')->middleware('role:Super Usuario');
        Route::get('/retrocesos/historial/{id}',            [RetrocesoHistorialController::class, 'show'])->name('retrocesos_historial_detalle')->middleware('role:Super Usuario');
    });

    /*
     |-- ACCESO GENERAL PARA TODO EL PERSONAL (Lectura y Consultas)
     |*/
    Route::get('/seer/index',                                           [SeerController::class, 'index'])->name('seer.index');
    Route::get('/poderes/index',                                        [PoderController::class, 'index'])->name('poderes');
    Route::get('/expedientes/index',                                    [ExpedienteController::class, 'index'])->name('expedientes.index');
    Route::get('/ratificaciones/index',                                 [TurnosController::class, 'index_ratificacion'])->name('index_ratificacion')->middleware('especialidad:ratificaciones_consultar');
    Route::get('/cumplimientos/index',                                  [SeerController::class, 'audiencias_cumplimiento'])->name('audiencias.cumplimiento')->middleware('especialidad:cumplimientos_consultar');
    Route::get('/cumplimientos/detalle/{id}',                           [SeerController::class, 'ver_pago_cumplimiento'])->name('pago_cumplimiento');
    Route::get('/seer/asseria',                                         [SeerController::class, 'create_asesoria'])->name('create_asesoria')->middleware('especialidad:asesoria_crear');
    Route::get('/revisar/indexAudiencia',                               [SeerController::class, 'todas_audiencias'])->name('todas_audiencias');
    // Vista rápida de la solicitud completa (modal del índice de audiencias, sólo consulta).
    Route::get('/revisar/indexAudiencia/solicitud/{id}',                [SeerController::class, 'todas_audiencias_solicitud'])->name('todas_audiencias.solicitud')->whereNumber('id');
    Route::get('/revisar/indexSolictudes',                              [SeerController::class, 'todas_solicitudes'])->name('todas_solicitudes');
    Route::get('/revisar/indexRatificaciones',                          [SeerController::class, 'todas_ratificaciones'])->name('todas_ratificaciones');
    // Trámites > Ratificaciones Múltiples (EN PRUEBA, sólo Super Usuario): documentos simulados,
    // en tablas aparte (ratificaciones_multiples_pruebas*); no toca citas, turnos ni pagos reales.
    Route::prefix('tramites/ratificaciones-multiples')->name('rm_pruebas.')->middleware('role:Super Usuario')
        ->controller(App\Http\Controllers\RatificacionMultiplePruebasController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'guardar')->name('guardar');
            Route::delete('/todas', 'borrarTodas')->name('borrar_todas');
            Route::get('/{prueba}', 'ver')->name('ver')->whereNumber('prueba');
            Route::delete('/{prueba}', 'borrar')->name('borrar')->whereNumber('prueba');
            Route::get('/{prueba}/acuse', 'acuse')->name('acuse')->whereNumber('prueba');
            Route::get('/{prueba}/solicitud', 'escrito')->name('solicitud')->whereNumber('prueba');
            Route::get('/{prueba}/lote', 'lote')->name('lote')->whereNumber('prueba');
            Route::get('/{prueba}/trabajador/{trabajador}', 'trabajador')->name('trabajador')->whereNumber(['prueba', 'trabajador']);
            Route::get('/{prueba}/trabajador/{trabajador}/{tipo}', 'documento')->name('documento')->whereNumber(['prueba', 'trabajador'])->whereIn('tipo', ['convenio', 'acta', 'constancia', 'incumplimiento']);
        });

    // La cita de la ratificación expiró hoy (llegó tarde) y la persona sí está: vuelve a la fila.
    Route::post('/revisar/ratificaciones/{id}/atender-tarde',           App\Http\Controllers\RatificacionTardeController::class)->name('ratificacion.atender_tarde')->whereNumber('id');
    Route::get('/revisar/indexCumplimientos',                           [SeerController::class, 'todos_complimientos'])->name('todos_complimientos');
    Route::get('/seer/estadistica',                                     [SeerController::class, 'estadistica'])->name('seer.estadistica');
    Route::get('/solicitudes/home',                                     [SeerController::class, 'solicitudes'])->name('solicitudes_index')->middleware('especialidad:solicitudes_revisar');
    // Seguimiento del caso: de la cita a en qué quedó (App\Support\SeguimientoCaso).
    Route::middleware('especialidad:solicitudes_revisar')->group(function () {
        Route::get('/seguimiento',                                      [App\Http\Controllers\SeguimientoController::class, 'index'])->name('seguimiento');
        Route::get('/seguimiento/solicitud/{id}',                       [App\Http\Controllers\SeguimientoController::class, 'verSolicitud'])->name('seguimiento.solicitud')->whereNumber('id');
        Route::get('/seguimiento/{clave}',                              [App\Http\Controllers\SeguimientoController::class, 'ver'])->name('seguimiento.ver')->where('clave', '[sc][0-9]+');
    });
    // Seguimiento de la solicitud en un modal desde revisar/iniciar audiencia (sin la
    // especialidad de solicitudes: lo abre el conciliador; las sedes se validan igual).
    Route::get('/seguimiento/audiencia/{id}',                           [App\Http\Controllers\SeguimientoController::class, 'modal'])->name('seguimiento.modal')->whereNumber('id');
    Route::post('/seer/aserorias',                                      [SeerController::class, 'store_asesorias'])->name('seer.store_asesoria');
    Route::post('/seer/EliminarAserorias',                               [SeerController::class, 'destroy_asesorias'])->name('seer.destroy_asesoria');
    Route::get('/seer/index',                                           [SeerController::class, 'index'])->name('seer');
    Route::get('/audienicas/cumplimietos/{id}',                         [SeerController::class, 'ver_pagos_audiencia'])->name('audiencia_cumplimientos');
    Route::get('/audiencias_Revisar/{id}/{isAudiencia?}',               [SeerController::class, 'solicitud_audiencia_revisar'])->name('solicitud_audiencia');
    Route::post('/audiencias/pagoA',                                    [SeerController::class, 'pagoA_audiencia'])->name('pagoA_audiencia'); // cumplimiento en audiencias
    Route::post('/guardar_edicion_audiencia',                           [SeerController::class, 'audiencia_confirmar'])->name('audiencia_confirmar');
    Route::get('/VerpdfPago/{id}',                                      [TurnosController::class, 'VerPDFPagos'])->name('PDFpagos');
    Route::get('/cumplimiento/consulta/{id}/{tipo}',                    [SeerController::class, 'consulta_cumplimiento'])->name('consulta_cumplimiento');
    Route::get('/cumplimiento/consultar/{id}/{tipo}',                   [SeerController::class, 'consulta_cumplimiento_ratificacion'])->name('consulta_cumplimiento_ratificacion');
    Route::post('/solicitud/guardarExpediente',                         [SeerController::class, 'guardar_expediente'])->name('subir_expediente'); //Subir expediente 
    Route::post('/solicitud/guardarExpedienteR',                        [TurnosController::class, 'guardar_expediente'])->name('subir_expediente_ratificacion'); //Subir expediente ratificacion
    Route::post('/cumplimientos/pagar-total',                        [SeerController::class, 'pagarTotalAudiencia'])->name('audiencia_pagar_total');
    Route::post('/seer/mostrar',                        [SeerController::class, 'mostrar_reporte'])->name('seer.mostar');


    //Solicitudes y casos de exepcion
        Route::get('/solicitudes/pedientes',                            [SeerController::class, 'solicitudes_pendientes'])->name('solicitudes_pendientes');
        Route::get('/solicitud/index',                                  [SeerController::class, 'mis_solicitudes'])->name('mis_solicitudes');
        Route::get('/solicitudes_revisar/{id}',                         [SeerController::class, 'solicitudes_pendientes_revisar'])->name('solicitud_revisar'); 
        Route::get('/solicitudes_editar/{id}',                          [SeerController::class, 'solicitudes_pendientes_editar'])->name('solicitud_editar'); 
        Route::post('/confirmar_solicitudes',                           [SeerController::class, 'solicitud_confirmar'])->name('confirmar_solicitud');
        Route::get('/eliminar_motivo/{id}/{id_motivo}',                 [SeerController::class, 'eliminar_motivo'])->name('eliminar_motivo');
        Route::get('/eliminar_motivo_solicitud/{id}/{id_motivo}',       [SeerController::class, 'eliminar_motivo_solicitud'])->name('eliminar_motivo_solicitud');
        Route::get('/eliminar_motivo_buzon/{id}/{id_motivo}',           [SeerController::class, 'eliminar_motivo_buzon'])->name('eliminar_motivo_buzon');
        Route::get('/solicitude/{id}',                                  [SeerController::class, 'regresa_eliminar'])->name('regresa_eliminar');
        Route::post('/solicitud/archivar_audiencia',                    [SeerController::class, 'guardar_audiencia_archivo'])->name('archivar_audiencia');
        Route::post('/solicitud/archivar_audienciaParte3',              [SeerController::class, 'guardar_audiencia_archivo_parte3'])->name('archivar_audiencia_parte3');
        Route::post('/solicitud/emitir_multas',                         [SeerController::class, 'emitir_multas'])->name('emitir_multas');
        Route::post('/solicitud/editar',                                [SeerController::class, 'editar_solicitud_con'])->name('editar_solicitud');
        Route::get('/solicitudes/solicitudes',                          [SeerController::class, 'solicitudes_todas'])->name('solicitudes_todas');
        Route::post('/audiencia/guardar',                               [SeerController::class, 'concluir_audiencia_conciliador'])->name('concluir_audiencia_conciliador');
        Route::post('/audiencia/guardarNC',                             [SeerController::class, 'concluir_audiencia_noconciliacion'])->name('concluir_audiencia_noconcialiacion');
        Route::post('/solicitudes/crear/PF',                            [SeerController::class, 'citado_personaF'])->name('insertar_citado_PF');
        Route::post('/solicitudes/guardar',                             [SeerController::class, 'guardar_rechazo'])->name('rechazar_solicitud');
        Route::get('/correcion_solicitudes/{id}',                       [SeerController::class, 'solicitud_consultarSolicitante'])->name('consulta_solicitante');
        Route::post('/correcion_solicitudes',                           [SeerController::class, 'solicitante_edicion'])->name('solicitante_edicion');
        Route::post('/solicitudes/actualiza',                           [SeerController::class, 'actualiza_citados'])->name('actualiza_citados');
        Route::get('/solicitudes/historialSolicitante',                 [SeerController::class, 'Historial_Solicitante'])->name('historial_solicitante');
        Route::post('/solicitud/guardarCitatoriosT',                    [SeerController::class, 'guardar_citatoriosT'])->name('subir_citatoriosT'); //Subir los citatorios entregados por el trabajador ya firmados
        Route::get('solicitudes',                                       [SeerController::class, 'solicitudesAuxiliares'])->name('solicitud');
        Route::get('tipoIndustriaA/{tipo_solicitud}',                   [SeerController::class, 'IndustriasAux'])->name('solicitud.industriaAuxiliar');
        Route::get('tipoIndustriaAP/{tipo_solicitud}',                  [SeerController::class, 'IndustriasAuxP'])->name('solicitud.industriaAuxiliarP');
        Route::get('TrabajadorA/{tipo_solicitud}',                      [SeerController::class, 'inicioSolicitud_auxiliar'])->name('trabajadorAuxiliar');
        Route::get('TrabajadorAP/{tipo_solicitud}',                     [SeerController::class, 'inicioSolicitud_auxiliarP'])->name('trabajadorAuxiliarP');
        Route::post('/agregar_solicitanteA',                            [SeerController::class, 'solicitud_parte1Aux'])->name('agregaSolicitanteA');
        Route::post('/agregar_solicitanteAP',                           [SeerController::class, 'solicitud_parte1AuxP'])->name('agregaSolicitanteAP');
        Route::post('guardar_solicitanteA',                             [SeerController::class, 'solicitud_parte2Aux'])->name('guardaSolicitanteA');
        Route::post('guardar_solicitanteAP',                            [SeerController::class, 'solicitud_parte2AuxP'])->name('guardaSolicitanteAP');
        Route::get('/agrega_citadoA/{id}',                              [SeerController::class, 'vista_citadoAux'])->name('agrega_citadoAux');
        Route::get('/agrega_citadoAP/{id}',                             [SeerController::class, 'vista_citadoAuxP'])->name('agrega_citadoAuxP');
        Route::post('/guardar_citadoA',                                 [SeerController::class, 'guardar_citadoAux'])->name('seer.citadosAux');
        Route::post('/guardar_citadoAP/{id}',                           [SeerController::class, 'guardar_citadoAuxP'])->name('seer.citadosAuxP');
        Route::get('/finalizaAux/{id}',                                 [SeerController::class, 'guardar_solicitudAux'])->name('seer.finalizaAux');
        Route::post('/finalizaAuxP/{id}',                               [SeerController::class, 'guardar_solicitudAuxP'])->name('seer.finalizaAuxP');
        Route::post('/solicitudes/abandonar',                           [SeerController::class, 'abandonarSolicitudAux'])->name('solicitud.abandonar');
        Route::get('/solicitudes/check-lock',                           [SeerController::class, 'checkSolicitudAuxLock'])->name('solicitud.checkLock');
        Route::get('/VerpdfcumplimientoTotal/{id}',                     [SeerController::class, 'VerPDFCumplimientoTotal'])->name('PDFcumplimientoTotal');
        Route::get('/audiencias/edicion/{id}/{audiencia_id}',           [SeerController::class, 'edicion_audienciaConcluida'])->name('edicion_audienciaConcluida'); //Vista de edición cuando la audiencia ya finalizó
        Route::post('/audiencias/Guardar_edicionA',                     [SeerController::class, 'Guarda_edicion_audienciaConcluida'])->name('Guarda_edicion_audienciaConcluida');
        Route::get('/cumplimiento/rechazar/rati/{id}',                  [SeerController::class, 'cumplimiento_rechazar_rati'])->name('cumplimiento_rechazar');
        Route::post('/cumplimiento/no_comparece/{id}',                  [SeerController::class, 'cumplimiento_incomparecencia'])->name('cumplimiento_incomparecencia');
        Route::get('/cumplimiento/PDFIncumplimiento/{id}',              [SeerController::class, 'PDFincumplimientoAudiencia'])->name('PDFincumplimientoAudiencia');
        Route::get('/cumplimiento/incomparecencia/{id}',                [SeerController::class, 'PDFIncomparecenciaCumplimiento'])->name('PDFIncomparecenciaCumplimiento');
        Route::post('/cumplimiento/pagar/pena/audiencia',               [SeerController::class, 'cumplimiento_pagar_con_pena_audiencia'])->name('cumplimiento_pagar_pena_audiencia');
        Route::get('/notificaciones/consultar/{id}',                    [SeerController::class, 'mostrar_citados'])->name('editar_citado');
        Route::get('/documentos/solicitante/identificacion/{id}',       [SeerController::class, 'ver_identificacion_solicitante'])->name('documento_identificacion_solicitante_ver_legacy')->middleware('signed');
        Route::get('/ObtenerCitatorios/{id}',                           [SeerController::class, 'mostrar_citatorios']);
        Route::get('/Verpdfcasosprevistos/{id}',                        [RecepcionController::class, 'VerPDFCasosPrevistos'])->name('VerPDFCasosPrevistos');
        Route::get('/Verpdfcanalizacion/{id}',                          [RecepcionController::class, 'VerPDFCanalizacion'])->name('VerPDFCanalizacion');
        Route::get('/cumplimiento/incomparecenciaRati/{id}',            [SeerController::class, 'PDFIncomparecenciaCumplimientoRati'])->name('PDFIncomparecenciaCumplimientoRati');
    //Poderes
        Route::get('/poder-guardar',                                    [PoderController::class, 'show'])->name('poder');
        Route::get('/PDF/acuseRegistro/{idAbogado}',                    [PoderController::class, 'VerPDFregistroAbogado'])->name('PDFregistroAbogado');
        Route::get('/poderes/index',                                    [PoderController::class, 'index'])->name('poderes.index');
        Route::get('/poderes/index',                                    [PoderController::class, 'index'])->name('poderes');
        Route::get('/poderes/create',                                   [PoderController::class, 'create'])->name('poderes.create');
        Route::get('/poderes/edit/{id}',                                [PoderController::class, 'edit'])->name('poderes.edit');
        Route::get('/poderes/history/{id}',                             [PoderController::class, 'history'])->name('poderes.history');
        Route::get('/poderes/history/detail/{id}',                      [PoderController::class, 'historyDetail'])->name('poderes.historyDetail');
        Route::get('/poderes/history/resumen/{id}',                     [PoderController::class, 'historialResumen'])->whereNumber('id')->name('poderes.historial.resumen');
        Route::post('/poderes/store',                                   [PoderController::class, 'store'])->name('poderes.store');
        Route::patch('/poderes/update/{post}',                          [PoderController::class, 'update'])->name('poderes.update');
        Route::delete('/poderes/destroy/{id}',                          [PoderController::class, 'destroy'])->name('poderes.destroy');
        Route::post('/poderes/agregar_representante',                   [PoderController::class, 'agregarRepresentante'])->name('poderes.agregar_representante');
        Route::get('/poderes/data-ajax',                                [PoderController::class, 'buscar_poderes_ajax'])->name('poderes.index.ajax');
        Route::get('/poderes/listado/{vigencia}',                       [PoderController::class, 'listado'])->whereIn('vigencia', ['vigentes', 'sin-vigencia'])->name('poderes.listado');
    //PDF Solicitudes    
        Route::get('/Verpdfincompetencias/{id}',                        [SeerController::class, 'VerPDFIncompetencia'])->name('PDFincompetencia');
        Route::get('/Verpdfcs/{id}',                                    [SeerController::class, 'VerPDFConvenioSol'])->name('PDFconveniosolicitud');
        Route::get('/Verpdfcr/{id}',                                    [SeerController::class, 'VerPDFConvenioRei'])->name('PDFconvenioreinstalacion');
        Route::get('/Verpdfacuse/{id}',                                 [SeerController::class, 'PDFacuseSolicitud'])->name('PDFacuse_solicitud');
        Route::get('/Verpdfnotificacion/{id}',                          [SeerController::class, 'PDFnotificacionSolicitante'])->name('PDFnotificacion_solicitante'); 
        Route::get('/Verpdfmulta/{id}/{id_solicitud}',                  [SeerController::class, 'VerPDFMulta'])->name('PDFmulta');       
        Route::get('/solicitud/pdfs/{id}',                              [SeerController::class, 'pdfCitatorio'])->name('PDFSolicitud');
        Route::get('solicitud/consultar/{id}',                          [SeerController::class, 'consultar_solicitudes'])->name('consultar_solicitud');
        Route::get('/audiencias/busqueda/buscar',                       [SeerController::class, 'audiencia_fecha'])->name('audiencia_fecha');
        Route::post('/historial/conciliador/busqueda',                  [SeerController::class, 'historial_conciliador'])->name('historial_conciliador');
        Route::get('/PDF/faltaInteres/{id}',                            [SeerController::class, 'VerPDFInteres'])->name('PDFfalltaInteres');
        Route::get('/Verpdfnoconciliacion/{id}',                        [SeerController::class, 'VerPDFNoConciliacion'])->name('PDFno_conciliacion');
        Route::get('/pdf/estadistica',                                  [PDFController::class, 'pdfEstadistica'])->name('PDFestaditica');
        Route::get('/VerpdfRnotificacion/{id}/{id_solicitud}',          [SeerController::class, 'VerPDFRNotificacion'])->name('PDFRazonNoticacion'); // Notificación exitosa, ATIENDE OTRA PERSONA, CITADO O NADIE
        Route::get('/VerpdfNotificacion/{id}/{id_solicitud}',           [SeerController::class, 'PDFnotificadoInstructivo'])->name('PDFInstructivo'); //Notificación por instructivo
        //Route::get('/VerpdfNotificacionNoExitosa/{id}/{id_solicitud}',  [SeerController::class, 'PDFnotificadoNoexitosa'])->name('PDFNoExitosa'); //Notificación No exitosa SE CONSTITUYE, CERRADO
        Route::get('/VerpdfNotificacionNoInt/{id}/{id_solicitud}',      [SeerController::class, 'PDFnotificadoNoexitosaInt'])->name('PDFNoExitosaInt'); //Notificación No exitosa NO SE LOCALIZA INTERIOR
        Route::get('/VerpdfNotificacionNoENS/{id}/{id_solicitud}',      [SeerController::class, 'PDFnotificadoNoexitosaNS'])->name('PDFnotificadoNoexitosaNS'); //Notificación No exitosa NO SE LOCALIZA INTERIOR
        Route::get('/VerpdfcPTULabora/{id}',                            [SeerController::class, 'VerPDFConvenioPTULabora'])->name('PDFconvenioPTU_SI_S'); //Convenio PTU SIGUE laborando el trabajador
        Route::get('/VerpdfcPTUNLabora/{id}',                           [SeerController::class, 'VerPDFConvenioPTUNoLabora'])->name('PDFconvenioPTU_NO_S'); //Convenio PTU ya NO labora el trabajador
        Route::get('/pdfsinPoder/{id}',                                 [App\Http\Controllers\ComparecenciaSinFacultadesController::class, 'pdf'])->name('PDFcompareceSP'); //Comparece representante legal sin poder (con lo capturado; ?citado=ID)
        Route::get('/Verpdfcumpumplimiento/{id}',                       [SeerController::class, 'VerPDFCumplimiento'])->name('PDFcumplimiento');
        Route::get('/VerpdfcumpumplimientoP/{id}',                      [SeerController::class, 'PDFcumplimientoParcial'])->name('PDFcumplimientoParcial');
        Route::get('/solicitudes/descargarCitatorios/{id}',             [SeerController::class, 'descargarCitatorios'])->name('descargarCitatorios'); //Vista para descargar y subircitatorios entregados por el trabajador
        Route::get('/VerpdfacuseConfirmacion/{id}',                     [SeerController::class, 'PDFacuseConfirmada'])->name('PDFacuseConfirmada'); //Acuse de solicitud confirmada
        Route::get('/VerpdfactaAudiencia/{id}',                         [SeerController::class, 'VerPDFAudiencia'])->name('VerPDFAudiencia');
        Route::get('/VerpdfmultaNot/{id}/{id_solicitud}',               [SeerController::class, 'VerPDFMultaNotificacion'])->name('PDFmultaNotificacion'); // Notificación de multa cuando finaliza exitosamente
        Route::get('/PDF/captura/{id}/{tipo}',                          [SeerController::class, 'VerPDFCaratula'])->name('PDFCaratulaInfo'); //Formato llenado por los solicitantes
        Route::get('/PDF/capturaConcilio/{id}/{tipo}',                  [SeerController::class, 'VerPDFCaratulaConcilio'])->name('PDFCaratulaInfoConcilio'); //Formato llenado por los solicitantes
        Route::get('/PDF/capturaConcilioR/{id}',                        [SeerController::class, 'VerPDFCaratulaConcilioR'])->name('PDFCaratulaInfoConcilioR'); //Formato llenado por los solicitantes
        Route::get('/VerPDFNoConciliacionIndividual/{id}',              [SeerController::class, 'VerPDFNoConciliacionIndividual'])->name('PDFnoConciliacionIndividual'); //Genera las constancias de no conciliación para mostrar de manera invividual por achivo
        Route::get('/VerpdfmultaInst/{id}/{id_solicitud}',              [SeerController::class, 'VerPDFMultaInstructivo'])->name('VerPDFMultaInstructivo'); // Notificación de multa por
        Route::get('/VerpdfmultaNConst/{id}/{id_solicitud}',            [SeerController::class, 'VerPDFMultaNoExitConstituye'])->name('VerPDFMultaNoExitConstituye'); // Notificación de multa NO Exitosa Se Constituye
        Route::get('/VerpdfNExitConst/{id}/{id_solicitud}',             [SeerController::class, 'VerPDFNoExitConstituye'])->name('VerPDFNoExitConstituye'); // Notificación NO Exitosa Se Constituye
        Route::get('/ObtenerCitatorios/{id}',                           [SeerController::class, 'mostrar_citatorios']);
        Route::get('/ObtenerConstancias/{id}',                          [SeerController::class, 'mostrar_noConciliacion']); //Constancias de no conciliación para visualizar en un modal
        Route::get('/citatorio/{id}',                                   [SeerController::class, 'pdfCitatorioAudiencia'])->name('pdfCitatorioAudiencia');

    //Plantillas
        Route::get('/plantillas/index',                             [SeerController::class, 'plantillas_index'])->name('plantillas_index');
        Route::get('/plantillas/ratificaciones',                    [SeerController::class, 'plantillas_ratificaciones'])->name('plantillas_ratificaciones');
        Route::get('reporte',                                       [SeerController::class, 'reporte_diario'])->name('reporte_diario');
    //Ruta de agregar citados
        Route::get('/agrega_documento/{id}',                        [SeerController::class, 'vista_documentos'])->name('agregar_documentos');
        Route::post('/solicitudes/patronal/guardar-citado/{id}',    [SeerController::class, 'guardar_citado_patronal'])->name('guardar.citado.patronal');
        Route::get('/cancelar_edicion',                             [SeerController::class, 'cancelar_edicion'])->name('cancelar_edicion');
    //Citados
        Route::post('/solicitud/guardar_citadoC',           [SeerController::class, 'insertar_citados_con'])->name('insertar_citado');
        Route::get('/solicitud/consultarC',                 [SeerController::class, 'consultar_citados_con'])->name('consultar_citados');
        Route::post('/agregar_citado_edicion',              [SeerController::class, 'agregar_citado_edicion'])->name('agregar_citado_edicion');
        Route::post('/audiencia/agregar_citado',            [SeerController::class, 'agregar_citado_audiencia_directo'])->name('agregar_citado_audiencia_directo');
        Route::delete('/borrar_citado_edicion',             [SeerController::class, 'borrar_citado_edicion'])->name('borrar_citado_edicion');
    //Ratificaciones
        Route::get('/ratificaciones/atender',               [TurnosController::class, 'revisar_ratificaciones_hoy'])->name('ratificacion_atender');
        Route::post('/ratificaciones/buscar',               [TurnosController::class, 'busqueda_ratificaciones'])->name('ratificacion_buscar');
        Route::get('/ratificaciones/concluir/{id}',         [TurnosController::class, 'concluir_ratificaciones'])->name('ratificacion_concluir');
        Route::post('/ratificacion/busqueda',               [TurnosController::class, 'busqueda_ratificaciones'])->name('ratificaciones_busqueda');
        Route::post('/guardar_manifestaciones',             [TurnosController::class, 'guardar_manifestacion'])->name('solicitudes.manidestaciones');
        Route::get('/ratificaciones/pagos/{id}',            [TurnosController::class, 'pagar_ratificacion'])->name('ratificacion_pagar');
        Route::get('/ratificaciones/cumplimietos/{id}',     [TurnosController::class, 'ver_pagos_rati'])->name('ratificacion_cumplimientos');
        Route::post('/ratificaciones/pagoA',                [TurnosController::class, 'pagoA_ratificacion'])->name('ratificacion_pagoA');
        Route::post('/ratificaciones/pago_pena',            [TurnosController::class, 'pagarConPenaRatificacion'])->name('ratificacion_pago_pena');
        Route::get('/ratificaciones/pagoR/{id}',           [TurnosController::class, 'pagoR_ratificacion'])->name('ratificacion_pagoR');
        Route::get('ratificaciones/consultar/{id}',         [TurnosController::class, 'consultar_ratificaciones'])->name('consultar_ratificacion');
        Route::get('ratificaciones/detalle/{id}',           [TurnosController::class, 'detalle_ratificacion'])->name('detalle_ratificacion')->whereNumber('id');
        Route::post('ratificaciones/editar',                [TurnosController::class, 'editar_ratificaciones'])->name('editar_ratificacion');
        Route::get('/PDF/falta_interes/{id}',               [TurnosController::class, 'VerPDFInteres'])->name('PDFfallta_interes');
        Route::get('/ratificaciones/pendientes',            [TurnosController::class, 'ratificacion_confirmadas'])->name('ratificacion_confirmadas'); 
        Route::get('/ratificaciones/pagoIncom/{id}',        [TurnosController::class, 'incomparecencia_rati'])->name('ratificacion_pagoIncom'); //No comparece el trabajador al pago
        Route::get('/ratificaciones/vista_previa/{id_solicitud}',       [TurnosController::class, 'vista_previa_ratificacion'])->name('vista_previa_ratificacion');
        Route::post('/ratificaciones/editarR',                          [TurnosController::class, 'editar_ratificacion_revisar'])->name('editar_ratificacion_revisar');
        Route::post('/seleccionar_abogado_ratificacion',                [TurnosController::class, 'seleccionar_abogado_ratificacion'])->name('seleccionar_abogado_ratificacion');
        Route::delete('/ratificaciones/concepto_eliminar_pago/{id_solicitud}',      [TurnosController::class, 'concepto_eliminar_pago_ratificacion'])->name('concepto_eliminar_pago_ratificacion');
        Route::delete('/ratificaciones/deduccion_eliminar_pago/{id_solicitud}',     [TurnosController::class, 'concepto_eliminar_deduccion_ratificacion'])->name('concepto_eliminar_deduccion_ratificacion');
        Route::delete('/ratificaciones/pago_eliminar_pago/{id_solicitud}',          [TurnosController::class, 'pago_eliminar_pago_ratificacion'])->name('pago_eliminar_pago_ratificacion');
        Route::post('/ratificaciones/terminar_ratificacion',            [TurnosController::class, 'terminar_ratificacion'])->name('terminar_ratificacion');
        Route::post('/ratificacion/pagar-total',                        [TurnosController::class, 'pagarTotalRatificacion'])->name('ratificacion_pagar_total');
        Route::get('/cumplimiento/incomparecenciaRati/{id}', [SeerController::class, 'PDFIncomparecenciaCumplimientoRati'])->name('PDFIncomparecenciaCumplimientoRati');
        
    //Oficialia de Partes
        Route::get('/oficialia/index_oficialia',                                    [SeerController::class, 'index_oficialia'])->name('index_oficialia');
        Route::post('/oficialia/generar_oficialia',                                 [SeerController::class, 'generar_oficialia'])->name('generar_oficialia');
        Route::post('/oficialia/concluir_oficialia',                                [SeerController::class, 'concluir_oficialia'])->name('concluir_oficialia');
        Route::post('/oficialia/turnar_oficialia',                                  [SeerController::class, 'turnar_oficialia'])->name('turnar_oficialia');

    //PDF Ratificaciones
        Route::get('/cumplimiento/PDFIncumplimientoR/{id}',             [TurnosController::class, 'PDFincumplimientoRatificacion'])->name('PDFincumplimientoRatificacion');
        Route::get('/VerpdfcPTUNLaboraRat/{id}',                        [TurnosController::class, 'VerPDFConvenioPTU_rat'])->name('PDFconvenioPTU_NO_R');
        Route::get('/Verpdf/{id}',                                      [TurnosController::class, 'VerPDF'])->name('PDFratifi');
        Route::get('/Verpdfaudiencia/{id}',                             [TurnosController::class, 'VerPDFAudiencia'])->name('PDFaudiencia');
        Route::get('/Verpdfc/{id}',                                     [TurnosController::class, 'VerPDFConvenio'])->name('PDFconvenioratificacion');
        Route::get('/VerpdfIncump/{id}',                                [TurnosController::class, 'VerPDFIncumplimiento'])->name('PDFincumplimiento');
        Route::get('/Verpdfinteres/{id}',                               [TurnosController::class, 'VerPDFInteres'])->name('PDFinteres');
        Route::get('/pdfincomTrabajador/{id}',                          [TurnosController::class, 'VerPDFIncomTrabajador'])->name('PDFincomparecenciaT');
        Route::post('/turnos/guardar',                                  [TurnosController::class, 'guardar_rechazo'])->name('rechazar_turnos');
        Route::get('/Verpdfcump/{id}',                                  [TurnosController::class, 'VerPDFCumplimiento'])->name('PDFcumplimientoR');
        
        Route::get('/ratificaciones/vista_previaCitas/{id_solicitud}',  [TurnosController::class, 'vista_previa_citas'])->name('vista_previa_citas'); //Vista previa de la vista citas(primera parte del llenado de la ratificación)
        Route::post('/ratificaciones/guardarEdicion_citas',             [TurnosController::class, 'guardarEdicion_citas'])->name('guardarEdicion_citas');
        Route::get('/ratificaciones/historialEdicion',                  [HistorialEdicionRatificacionController::class, 'index'])->name('historial_edicion_ratificaciones')->middleware('role:Super Usuario|Enlace|Auxiliar');
        Route::get('/ratificaciones/historialEdicion/{id}',             [HistorialEdicionRatificacionController::class, 'show'])->name('historial_edicion_ratificaciones_detalle')->middleware('role:Super Usuario|Enlace|Auxiliar');
        Route::get('/ratificaciones/buscar-abogados-ajax',              [TurnosController::class, 'buscar_abogados_ajax'])->name('buscar_abogados_ajax');
        Route::get('/cumplimiento/rechazara/{id}',                      [SeerController::class, 'cumplimiento_rechazar_audiencia'])->name('cumplimiento_rechazar_audiencia');
        Route::post('/turnos/mostrar',                                  [TurnosController::class, 'mostrar'])->name('turnos_mostrar');
        Route::post('/turnos/archivar',          [TurnosController::class, 'archivar_ratificacion'])->name('archivar_ratificacion');

    //Documentos
            Route::get('/INE_Solicitante/{id}',                         [SeerController::class, 'Ver_INE_Solicitante'])->name('PDF_INE_solicitante');
            Route::get('/documentos/solicitante/identificacion/{id}',   [SeerController::class, 'ver_identificacion_solicitante'])->name('documento_identificacion_solicitante_ver_legacy')->middleware('signed');
            Route::get('/VerDcocumentosRatificacion/{id}',              [TurnosController::class, 'VerDocumentosRatificacion'])->name('VerDocumentosRatificacion')->middleware('signed');
            Route::get('/VerDcocumentosRatificacionModal/{id}',         [TurnosController::class, 'VerDocumentosRatificacionModal'])->name('VerDocumentosRatificacionModal')->middleware('signed');
            Route::get('/documentos/ratificacion/{id}',                 [TurnosController::class, 'ver_documento_subido'])->name('documento_ratificacion_ver')->middleware('signed');
            Route::get('/documentos/solicitud/{id}',                    [SeerController::class, 'ver_documento_subido'])->name('documento_solicitud_ver')->middleware('signed');
            Route::get('/VerDcocumentos/{id}',                          [SeerController::class, 'VerDocumentosAudiencia'])->name('VerDocumentosAudiencia')->middleware('signed');
            Route::get('/documentos/solicitud/{id_solicitud}/{filename}', [SeerController::class, 'verImagenDocumento'])->name('documentos.ver_imagen')->middleware('signed');
            Route::get('/documento/identificacion-solicitante/{id}',    [SeerController::class, 'documento_identificacion_solicitante_ver'])->name('documento_identificacion_solicitante_ver')->middleware('signed');
            Route::get('/documentos_ver/{tipo}/{id}/{archivo}',             [SeerController::class, 'verPDF'])->name('documentos.ver')->middleware('signed')
                ->where('archivo', '.+'); // hay nombres viejos con "/" (razón social con "Y/O")
});
