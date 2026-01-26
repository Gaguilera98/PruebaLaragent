<?php

namespace App\Livewire\Chatflotante;

use Livewire\Component;

class OpenaiChat extends Component
{
    public bool $abierto = false;

    public function toggleChat()
    {
        $this->abierto = !$this->abierto;
        
        if ($this->abierto) {
            $this->dispatch('chatOpened');
        }
    }

    public function render()
    {
        return view('livewire.chatflotante.openai-chat');
    }
}
