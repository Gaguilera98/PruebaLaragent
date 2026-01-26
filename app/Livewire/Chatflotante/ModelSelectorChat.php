<?php

namespace App\Livewire\Chatflotante;

use Livewire\Component;
use Livewire\Attributes\On;
use Livewire\Attributes\Prop;

/**
 * Selector de modelos específico para el chat flotante
 * 
 * Props esperadas:
 * - models: array<string,string> [key => label]
 * - selected: string clave actual
 * - eventName: string nombre del evento a emitir al seleccionar
 * - title: string título del selector
 */
class ModelSelectorChat extends Component
{
    #[Prop]
    public array $models = [];
    
    #[Prop]
    public string $selected = '';
    
    #[Prop]
    public ?string $eventName = null;
    
    #[Prop]
    public string $title = 'Modelo de IA';
    
    public bool $isOpen = false;

    public function mount()
    {
        // Si no hay modelo seleccionado o no es válido, seleccionar el primero disponible
        if (empty($this->selected) || !isset($this->models[$this->selected])) {
            $this->selected = array_key_first($this->models) ?? '';
        }
    }
    
    /**
     * Cambia el modelo seleccionado y emite el evento correspondiente
     */
    public function cambiarModelo(string $key)
    {
        $this->selected = $key; 
        $this->isOpen = false; // Cerrar el dropdown
        
        // Emitir el evento configurado
        if ($this->eventName && $this->eventName !== '') {
            $this->dispatch($this->eventName, key: $key);
        } else {
            // Evento por defecto si no se especifica
            $this->dispatch('chat-model-selected', key: $key);
        }
    }
    
    /**
     * Toggle del dropdown
     */
    public function toggleDropdown()
    {
        $this->isOpen = !$this->isOpen;
    }
    
    // Helper para obtener el nombre del modelo
    public function getModelName(string $key): string
    {
        $model = $this->models[$key] ?? null;
        if (is_array($model)) {
            return $model['name'] ?? 'Desconocido';
        }
        return $model ?? 'Desconocido';
    }

    // Helper para verificar si el modelo tiene información detallada
    public function hasDetailedInfo(string $key): bool
    {
        return isset($this->models[$key]) && is_array($this->models[$key]);
    }
    
    public function render()
    {
        return view('livewire.chatflotante.model-selector-chat');
    }
}
