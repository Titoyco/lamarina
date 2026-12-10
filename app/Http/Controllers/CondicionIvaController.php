<?php

namespace App\Http\Controllers;

use App\Models\CondicionIva;
use Illuminate\Http\Request;

class CondicionIvaController extends Controller
{
    public function index(Request $request)
    {
        $query = CondicionIva::withCount('proveedores');

        if ($request->filled('search')) {
            $search = trim((string) $request->search);
            $query->where(function ($q) use ($search) {
                $q->where('nombre', 'LIKE', "%{$search}%")
                  ->orWhere('codigo_afip', 'LIKE', "%{$search}%");
            });
        }

        $condiciones = $query->orderBy('codigo_afip', 'asc')
            ->orderBy('nombre', 'asc')
            ->get();

        return view('sistema.condiciones_iva.index', compact('condiciones'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'nombre'      => 'required|string|max:120|unique:condiciones_iva,nombre',
            'codigo_afip' => 'nullable|string|max:20',
        ], [
            'nombre.required' => 'El nombre de la condición de IVA es obligatorio.',
            'nombre.unique'   => 'Ya existe una condición de IVA con ese nombre.',
        ]);

        CondicionIva::create([
            'nombre'      => trim($validated['nombre']),
            'codigo_afip' => isset($validated['codigo_afip']) && trim((string) $validated['codigo_afip']) !== ''
                ? trim((string) $validated['codigo_afip'])
                : null,
        ]);

        return redirect()->route('sistema.condiciones-iva.index')
            ->with('success', 'Condición de IVA creada correctamente.');
    }

    public function update(Request $request, CondicionIva $condicionIva)
    {
        $validated = $request->validate([
            'nombre'      => 'required|string|max:120|unique:condiciones_iva,nombre,' . $condicionIva->id,
            'codigo_afip' => 'nullable|string|max:20',
        ], [
            'nombre.required' => 'El nombre de la condición de IVA es obligatorio.',
            'nombre.unique'   => 'Ya existe otra condición de IVA con ese nombre.',
        ]);

        $condicionIva->update([
            'nombre'      => trim($validated['nombre']),
            'codigo_afip' => isset($validated['codigo_afip']) && trim((string) $validated['codigo_afip']) !== ''
                ? trim((string) $validated['codigo_afip'])
                : null,
        ]);

        return redirect()->route('sistema.condiciones-iva.index')
            ->with('success', 'Condición de IVA actualizada correctamente.');
    }

    public function destroy(CondicionIva $condicionIva)
    {
        if ($condicionIva->proveedores()->exists()) {
            return redirect()->route('sistema.condiciones-iva.index')
                ->with('error', 'No se puede eliminar esta condición de IVA porque tiene proveedores asociados.');
        }

        $condicionIva->delete();

        return redirect()->route('sistema.condiciones-iva.index')
            ->with('success', 'Condición de IVA eliminada correctamente.');
    }
}
