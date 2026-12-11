<?php

namespace App\Http\Controllers;

use App\Models\Cliente;
use App\Models\ClienteNovedad;
use App\Models\Sucursal;
use Carbon\Carbon;
use Illuminate\Http\Request;

class ClienteComentarioController extends Controller
{
    /**
     * Listado ABM de comentarios / novedades de todos los clientes.
     */
    public function index(Request $request)
    {
        $search = trim((string) $request->input('search', ''));
        $jurisdiccion = strtolower(trim((string) $request->input('jurisdiccion', 'todos')));
        $idSucursal = $request->filled('id_sucursal') && is_numeric($request->id_sucursal)
            ? (int) $request->id_sucursal
            : null;
        $idCliente = $request->filled('id_cliente') && is_numeric($request->id_cliente)
            ? (int) $request->id_cliente
            : null;
        $desde = trim((string) $request->input('desde', ''));
        $hasta = trim((string) $request->input('hasta', ''));

        $query = ClienteNovedad::with(['cliente.sucursal', 'user'])
            ->select('cliente_novedades.*')
            ->join('clientes', 'clientes.id', '=', 'cliente_novedades.id_cliente')
            ->leftJoin('sucursales', 'sucursales.id', '=', 'clientes.id_sucursal');

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('cliente_novedades.mensaje', 'like', "%{$search}%")
                  ->orWhere('cliente_novedades.usuario_nombre', 'like', "%{$search}%")
                  ->orWhere('clientes.nombre', 'like', "%{$search}%")
                  ->orWhere('clientes.dni', 'like', "%{$search}%")
                  ->orWhere('clientes.nro_cuenta', 'like', "%{$search}%");
            });
        }

        if ($jurisdiccion === 'chubut') {
            $query->where('sucursales.id_provincia', 1);
        } elseif ($jurisdiccion === 'tdf') {
            $query->where('sucursales.id_provincia', 2);
        }

        if ($idSucursal) {
            $query->where('clientes.id_sucursal', $idSucursal);
        }

        if ($idCliente) {
            $query->where('cliente_novedades.id_cliente', $idCliente);
        }

        if ($desde !== '') {
            $query->whereDate('cliente_novedades.created_at', '>=', $desde);
        }

        if ($hasta !== '') {
            $query->whereDate('cliente_novedades.created_at', '<=', $hasta);
        }

        $comentarios = $query
            ->orderByDesc('cliente_novedades.created_at')
            ->orderByDesc('cliente_novedades.id')
            ->paginate(30)
            ->withQueryString();

        $sucursales = Sucursal::orderBy('id')->get();
        $clienteFiltrado = $idCliente ? Cliente::with('sucursal')->find($idCliente) : null;

        return view('sistema.comentarios_clientes.index', compact(
            'comentarios',
            'sucursales',
            'search',
            'jurisdiccion',
            'idSucursal',
            'idCliente',
            'clienteFiltrado',
            'desde',
            'hasta'
        ));
    }

    /**
     * Alta de un nuevo comentario / novedad para un cliente.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'id_cliente' => 'required|exists:clientes,id',
            'mensaje'    => 'required|string|min:2|max:2000',
            'fecha'      => 'nullable|date',
        ], [
            'id_cliente.required' => 'Debe seleccionar un cliente.',
            'id_cliente.exists'   => 'El cliente seleccionado no existe.',
            'mensaje.required'    => 'Debe escribir el texto del comentario.',
            'mensaje.min'         => 'El comentario debe tener al menos 2 caracteres.',
        ]);

        $novedad = new ClienteNovedad([
            'id_cliente'     => (int) $validated['id_cliente'],
            'user_id'        => auth()->id(),
            'usuario_nombre' => auth()->user()?->name ?? 'Operador',
            'mensaje'        => trim($validated['mensaje']),
            'origen_accion'  => $request->input('origen_accion', 'manual_sistema'),
        ]);

        if (!empty($validated['fecha'])) {
            $fecha = Carbon::parse($validated['fecha'])->setTimeFrom(now());
            $novedad->created_at = $fecha;
            $novedad->updated_at = now();
        }

        $novedad->save();

        if ($request->boolean('redirect_back')) {
            return back()->with('success', 'Comentario agregado correctamente.');
        }

        return redirect()->route('sistema.comentarios-clientes.index')
            ->with('success', 'Comentario registrado correctamente.');
    }

    /**
     * Modificación de un comentario existente.
     */
    public function update(Request $request, ClienteNovedad $comentario)
    {
        $validated = $request->validate([
            'mensaje' => 'required|string|min:2|max:2000',
            'fecha'   => 'nullable|date',
        ], [
            'mensaje.required' => 'El texto del comentario es obligatorio.',
            'mensaje.min'      => 'El comentario debe tener al menos 2 caracteres.',
        ]);

        $comentario->mensaje = trim($validated['mensaje']);
        if (!empty($validated['fecha'])) {
            $horaOrig = $comentario->created_at ? $comentario->created_at->format('H:i:s') : now()->format('H:i:s');
            $comentario->created_at = Carbon::parse($validated['fecha'] . ' ' . $horaOrig);
        }
        $comentario->save();

        return back()->with('success', 'Comentario actualizado correctamente.');
    }

    /**
     * Baja de un comentario.
     */
    public function destroy(ClienteNovedad $comentario)
    {
        $comentario->delete();

        return back()->with('success', 'Comentario eliminado correctamente.');
    }
}
