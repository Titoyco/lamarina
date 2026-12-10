<?php

namespace App\Http\Controllers;

use App\Models\EstadoBanco;
use Illuminate\Http\Request;

class EstadoBancoController extends Controller
{
    /**
     * Muestra el listado de códigos de estado bancario (ABM consolidado).
     */
    public function index(Request $request)
    {
        $query = EstadoBanco::query();

        if ($request->filled('search')) {
            $search = trim((string) $request->search);
            $query->where(function ($q) use ($search) {
                $q->where('codigo', 'LIKE', "%{$search}%")
                  ->orWhere('descripcion', 'LIKE', "%{$search}%");
            });
        }

        $estadosBanco = $query->orderBy('codigo', 'asc')
                              ->paginate(25)
                              ->withQueryString();

        return view('sistema.estados_banco.index', compact('estadosBanco'));
    }

    /**
     * Guarda un nuevo código de estado de banco.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'codigo'      => 'required|string|max:10|unique:estados_banco,codigo',
            'descripcion' => 'required|string|max:191',
        ], [
            'codigo.required'      => 'El código de banco es obligatorio.',
            'codigo.unique'        => 'Este código de banco ya existe en la base de datos.',
            'descripcion.required' => 'La descripción es obligatoria.',
        ]);

        $validated['codigo'] = strtoupper(trim($validated['codigo']));
        $validated['descripcion'] = trim($validated['descripcion']);

        EstadoBanco::create($validated);

        return redirect()->route('sistema.estados-banco.index')
                         ->with('success', 'Código de estado bancario creado correctamente.');
    }

    /**
     * Actualiza un código de estado de banco en la base de datos.
     */
    public function update(Request $request, EstadoBanco $estadoBanco)
    {
        $validated = $request->validate([
            'codigo'      => 'required|string|max:10|unique:estados_banco,codigo,' . $estadoBanco->id,
            'descripcion' => 'required|string|max:191',
        ], [
            'codigo.required'      => 'El código de banco es obligatorio.',
            'codigo.unique'        => 'Este código de banco ya pertenece a otro registro.',
            'descripcion.required' => 'La descripción es obligatoria.',
        ]);

        $validated['codigo'] = strtoupper(trim($validated['codigo']));
        $validated['descripcion'] = trim($validated['descripcion']);

        $estadoBanco->update($validated);

        return redirect()->route('sistema.estados-banco.index')
                         ->with('success', 'Código de estado bancario actualizado correctamente.');
    }

    /**
     * Elimina un código de estado de banco.
     */
    public function destroy(EstadoBanco $estadoBanco)
    {
        $estadoBanco->delete();

        return redirect()->route('sistema.estados-banco.index')
                         ->with('success', 'Código de estado bancario eliminado correctamente.');
    }
}
