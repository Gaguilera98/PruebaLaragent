<?php

namespace App\Livewire\Costs\Credits;

use Livewire\Component;

class ManageAccountCredits extends Component
{
    public function mount()
    {
        // Verificar permisos
        if (!auth()->user()->haveFullAccess()) {
            abort(403, 'No tienes permisos para acceder a esta página.');
        }
    }
    
    public function render()
    {
        return view('livewire.costs.credits.manage-account-credits')
        ->layout('layouts.app');
    }
}
