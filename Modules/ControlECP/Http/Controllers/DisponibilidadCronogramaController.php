<?php

namespace Modules\ControlECP\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Modules\ControlECP\Entities\DisponibilidadCronograma;

class DisponibilidadCronogramaController extends Controller
{
    public function store(Request $request)
    {
        if ($response = $this->verificarAccesoInstructor()) {
            return $response;
        }

        $modal = $this->modalDisponibilidad($request);
        $data = $this->validarFranja($request, $modal);
        if ($data instanceof \Illuminate\Http\RedirectResponse) {
            return $data;
        }

        if ($this->hayCruce($data)) {
            return back()->withErrors([
                'disponibilidad' => 'La franja se cruza con otra franja activa de ese día.',
            ])->withInput()->with('modal_abrir', $modal);
        }

        DisponibilidadCronograma::create([
            'id_usuario' => Auth::id(),
            'dia_semana' => $data['dia_semana'],
            'hora_inicio' => $data['hora_inicio'],
            'hora_fin' => $data['hora_fin'],
            'habilitada' => true,
            'vigente' => true,
            'fecha_registro' => now(),
        ]);

        return back()->with('success', 'La franja para actividades fue agregada.')
            ->with('modal_abrir', $modal);
    }

    public function update(Request $request, int $id)
    {
        if ($response = $this->verificarAccesoInstructor()) {
            return $response;
        }

        $franja = DisponibilidadCronograma::where('id_disponibilidad_cronograma', $id)
            ->where('id_usuario', Auth::id())
            ->where('vigente', true)
            ->firstOrFail();

        $modal = $this->modalDisponibilidad($request, true);
        $data = $this->validarFranja($request, $modal, false);
        if ($data instanceof \Illuminate\Http\RedirectResponse) {
            return $data->with('modal_id', $id);
        }
        $data['dia_semana'] = $franja->dia_semana;

        if ($this->hayCruce($data, $id)) {
            return back()->withErrors([
                'disponibilidad' => 'El horario se cruza con otra franja activa de ese día.',
            ])->withInput()->with('modal_abrir', $modal)
                ->with('modal_id', $id);
        }

        $franja->update([
            'hora_inicio' => $data['hora_inicio'],
            'hora_fin' => $data['hora_fin'],
        ]);

        return back()->with('success', 'La franja para actividades fue actualizada.')
            ->with('modal_abrir', $this->modalDisponibilidad($request));
    }

    public function cambiarEstado(Request $request, int $id)
    {
        if ($response = $this->verificarAccesoInstructor()) {
            return $response;
        }

        $data = $request->validate([
            'habilitada' => ['required', 'boolean'],
        ]);
        $modal = $this->modalDisponibilidad($request);
        $franja = DisponibilidadCronograma::where('id_disponibilidad_cronograma', $id)
            ->where('id_usuario', Auth::id())
            ->where('vigente', true)
            ->firstOrFail();

        if ((bool) $data['habilitada'] && !$franja->habilitada && $this->hayCruce([
            'dia_semana' => $franja->dia_semana,
            'hora_inicio' => substr($franja->hora_inicio, 0, 5),
            'hora_fin' => substr($franja->hora_fin, 0, 5),
        ], $id)) {
            return back()->withErrors([
                'disponibilidad' => 'No se puede activar la franja porque se cruza con otra franja activa.',
            ])->with('modal_abrir', $modal);
        }

        $franja->habilitada = (bool) $data['habilitada'];
        $franja->save();

        return back()->with('success', $franja->habilitada
            ? 'La franja para actividades fue activada.'
            : 'La franja para actividades fue desactivada.')
            ->with('modal_abrir', $modal);
    }

    private function modalDisponibilidad(Request $request, bool $editar = false): string
    {
        $rol = $request->routeIs('controlecp.administrador.cronograma.disponibilidad.*')
            ? 'Admin'
            : 'Instructor';

        return ($editar ? 'modalEditar' : 'modal') . 'DisponibilidadActividad' . $rol;
    }

    private function validarFranja(Request $request, string $modal, bool $incluirDia = true)
    {
        $rules = [
            'hora_inicio' => ['required', 'date_format:H:i', 'after_or_equal:08:00', 'before:15:00'],
            'hora_fin' => ['required', 'date_format:H:i', 'after:hora_inicio', 'before_or_equal:15:00'],
        ];
        if ($incluirDia) {
            $rules['dia_semana'] = ['required', 'integer', 'between:1,5'];
        }

        $validator = Validator::make($request->all(), $rules, [
            'dia_semana.required' => 'Selecciona el día de la semana.',
            'hora_inicio.after_or_equal' => 'La franja debe iniciar a partir de las 8:00 a. m.',
            'hora_inicio.before' => 'La hora de inicio debe ser antes de las 3:00 p. m.',
            'hora_fin.after' => 'La hora final debe ser posterior a la inicial.',
            'hora_fin.before_or_equal' => 'La franja debe finalizar como máximo a las 3:00 p. m.',
        ]);

        if ($validator->fails()) {
            return back()->withErrors($validator)->withInput()->with('modal_abrir', $modal);
        }

        return $validator->validated();
    }

    private function hayCruce(array $data, ?int $excluirId = null): bool
    {
        return DisponibilidadCronograma::where('id_usuario', Auth::id())
            ->where('dia_semana', $data['dia_semana'])
            ->where('vigente', true)
            ->where('habilitada', true)
            ->when($excluirId, fn ($query) => $query->where('id_disponibilidad_cronograma', '!=', $excluirId))
            ->where('hora_inicio', '<', $data['hora_fin'])
            ->where('hora_fin', '>', $data['hora_inicio'])
            ->exists();
    }

    private function verificarAccesoInstructor()
    {
        $user = Auth::user();
        if (!$user || (!$user->hasRole('controlecp.instructor') && !$user->hasRole('controlecp.admin'))) {
            return redirect()->route('controlecp.index')
                ->with('error', 'No tienes permisos para gestionar tus franjas de actividades.');
        }

        return null;
    }
}
