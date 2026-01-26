<?php

namespace App\Livewire\Chatflotante;

use App\Models\Generated;
use App\Services\OpenAiService;
use App\Services\AnthropicService;
use App\Services\PerplexityService;
use App\Services\LangchainService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Livewire\Component;
use Livewire\Attributes\On;

class Chat extends Component
{
    public $abierto = false;
    public $mensaje = '';
    public $mensajes = []; // para almacenar el historial
    public $isTyping = false; // Para mostrar el indicador de escritura
    public $documentos = []; // Para almacenar la lista de documentos
    public $documentoSeleccionado = null; // Para guardar el ID del documento seleccionado
    public $documentoInfo = null; // Para guardar la información del documento seleccionado
    
    // Selector de modelos
    public $modeloSeleccionado = 'gpt-5';
    public $modelosDisponibles = [
        'gpt-5' => 'ChatGPT',
        'claude-3.5-sonnet' => 'Claude'
    ];

    public function mount()
    {
        $this->mensajes = session()->get('chat_mensajes', []);
        // Cargar los documentos del usuario
        $this->cargarDocumentos();
        // Cargar modelo seleccionado de la sesión
        $this->modeloSeleccionado = session()->get('chat_modelo', 'gpt-5');
    }

    /**
     * Carga los documentos generados según los permisos del usuario
     */
    public function cargarDocumentos()
    {
        $user = auth()->user();
        
        // Crear la consulta base
        $query = Generated::select('id', 'name', 'key', 'account_id', 'created_at')
                          ->orderBy('created_at', 'desc')
                          ->limit(30); // Limitamos a 30 documentos recientes
        
        // Si el usuario es Super Admin o Admin, puede ver todos los documentos
        if ($user->roles->pluck('name')->contains(fn($rol) => in_array($rol, ['Admin', 'Super Admin']))) {
            $documentos = $query->get();
        } else {
            $accountIds = $user->accounts->pluck('id')->toArray();
            $documentos = $query->whereIn('account_id', $accountIds)->get();
        }
        
        
        // Transformar los datos para el selector
        $this->documentos = $documentos->map(function($doc) {
            $tipo = $this->getTipoDocumento($doc->key);
            return [
                'id' => $doc->id,
                'texto' => "[{$tipo}] {$doc->name}",
                'tipo' => $doc->key,
                'fecha' => $doc->created_at->format('d/m/Y')
            ];
        })->toArray();
    }
    
    /**
     * Obtiene un nombre amigable para el tipo de documento
     */
    private function getTipoDocumento($key)
    {
        $tipos = [
            'Brief' => 'Brief',
            'Genesis' => 'Génesis',
            'Investigacion' => 'Investigación',
            'Creatividad' => 'Asistente Creativo',
            'Grafica' => 'Asistente Gráfico',
            'SocialMedia' => 'Social Media',
            'Innovacion' => 'Innovación'
        ];
        
        return $tipos[$key] ?? $key;
    }


    /**
     * Maneja el cambio de modelo desde el ModelSelector
     */
    #[On('chat-flotante-model-selected')]
    public function cambiarModelo($key)
    {
        $this->modeloSeleccionado = $key;
        // Guardar en sesión
        session()->put('chat_modelo', $key);
        
        // Informar al usuario sobre el cambio
        $nombreModelo = $this->modelosDisponibles[$key]['name'] ?? $key;
        $this->mensajes[] = [
            'tipo' => 'sistema',
            'texto' => "Modelo cambiado a: {$nombreModelo}"
        ];
        
        // Actualizar la sesión
        session()->put('chat_mensajes', $this->mensajes);
        $this->dispatch('mensajeEnviadoFlotante');
    }
    
    /**
     * Cuando se selecciona un documento
     */
    public function seleccionarDocumento()
    {
        if (!$this->documentoSeleccionado) {
            $this->documentoInfo = null;
            return;
        }

        // Buscar el documento seleccionado
        $documento = Generated::find($this->documentoSeleccionado);
        
        if ($documento) {
            $user = auth()->user();
            $puedeAcceder = $user->roles->pluck('name')->contains(fn($rol) => in_array($rol, ['Admin', 'Super Admin'])) ||
                $user->accounts->pluck('id')->contains($documento->account_id);

            
            if ($puedeAcceder) {
                // Guardar información resumida del documento
                $this->documentoInfo = [
                    'id' => $documento->id,
                    'name' => $documento->name,
                    'tipo' => $this->getTipoDocumento($documento->key),
                    'cuenta' => $documento->account ? $documento->account->name : 'Sin cuenta'
                ];
                
                // Guardar el ID en la sesión para futuras consultas
                session()->put('chat_documento', $documento->id);
            } else {
                $this->documentoInfo = null;
                session()->forget('chat_documento');
               
            }
        } else {
            $this->documentoInfo = null;
            session()->forget('chat_documento');
        }
    }

    public function toggleChat()
    {
        $this->abierto = !$this->abierto;
        
        if ($this->abierto) {
            // Cuando se abre, emitir un evento
            $this->dispatch('toggleChatFlotante');
        }
    }

    public function enviarMensaje()
    {
        if (trim($this->mensaje) === '') return;

        // Guardar una copia del mensaje
        $mensajeUsuario = $this->mensaje;
        
        $this->mensajes[] = [
            'tipo' => 'usuario',
            'texto' => $this->mensaje
        ];
        
        $this->mensaje = '';
        $this->isTyping = true;
        
        // Actualizar la sesión inmediatamente
        session()->put('chat_mensajes', $this->mensajes);
        
        // Dispatch con animación de transición más rápida
        $this->dispatch('mensajeEnviadoFlotante');
        
        // Si hay un documento seleccionado, agregar contexto al mensaje
        $contextoDocumento = '';
        if ($this->documentoInfo) {
            $contextoDocumento = "Estoy consultando sobre el documento \"{$this->documentoInfo['name']}\" de tipo {$this->documentoInfo['tipo']}. ";
        }
        
        // Un pequeño retraso antes de solicitar la respuesta
        $this->dispatch('obtenerRespuestaAIFlotante', mensaje: $contextoDocumento . $mensajeUsuario);
    }

    #[On('obtenerRespuestaAIFlotante')]
    public function obtenerRespuestaAI($mensaje)
    {
        try {
            // Si hay un documento seleccionado, obtener su contenido para contextualizar
            $documentoId = session()->get('chat_documento');
            $documento = null;
            
            if ($documentoId) {
                $documento = Generated::find($documentoId);
            }
            
            // Preparar el prompt con o sin contexto del documento
            $respuesta = $this->iniciarLlamadaAI($mensaje, $documento);
            
            $this->isTyping = false;
            
            if (isset($respuesta['data'])) {
                $this->mensajes[] = [
                    'tipo' => 'bot',
                    'texto' => $respuesta['data']
                ];
            } else {
                // Mensaje de error más amigable
                $error_msg = $respuesta['error'] ?? 'No se pudo procesar tu solicitud';
                \Log::error('Error en respuesta del asistente', [
                    'error' => $error_msg,
                    'prompt' => $mensaje
                ]);
                
                $this->mensajes[] = [
                    'tipo' => 'bot',
                    'texto' => 'Lo siento, estoy teniendo problemas para procesar tu solicitud. Por favor, intenta nuevamente con una consulta diferente.'
                ];
            }
            
            $this->dispatch('respuestaRecibidaFlotante');
            session()->put('chat_mensajes', $this->mensajes);
        } catch (\Exception $e) {
            $this->isTyping = false;
            \Log::error('Excepción en obtenerRespuestaAI', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            
            $this->mensajes[] = [
                'tipo' => 'bot',
                'texto' => 'Ha ocurrido un error inesperado. Por favor, intenta nuevamente más tarde.'
            ];
            
            $this->dispatch('respuestaRecibidaFlotante');
            session()->put('chat_mensajes', $this->mensajes);
        }
    }

    public function iniciarLlamadaAI($instruccion, $documento = null)
    {
        // Ahora usamos LangchainService directamente
        return $this->callLangchainService($instruccion, $documento);
        
        /* CÓDIGO ANTERIOR - Comentado para usar LangchainService
        // Simular el flujo según el modelo seleccionado
        switch ($this->modeloSeleccionado) {
            case 'gpt-5':
                return $this->callOpenAi($instruccion, $documento);
            
            case 'claude-3.5-sonnet':
                return $this->callClaude($instruccion, $documento);
            
            case 'claude-3.5-haiku':
                return $this->simularClaudeHaiku($instruccion, $documento);
            
            default:
                return ['data' => 'Modelo no reconocido: ' . $this->modeloSeleccionado];
        }
        */
    }

    /**
     * Llama al servicio de Langchain con Flask
     */
    private function callLangchainService($instruccion, $documento = null)
    {
        try {
            // Preparar el prompt con contexto del documento si existe
            $mensaje = $instruccion;
            if ($documento) {
                $contenido = substr($documento->value, 0, 4000); // Limitar contenido
                $mensaje = "Contexto del documento '{$documento->name}':\n{$contenido}\n\nConsulta del usuario: {$instruccion}";
            }
            
            // Obtener el session_id de la sesión de Laravel (si existe)
            $session_id = session()->get('langchain_session_id', '');
            
            // Determinar el modelo a usar (puedes cambiar esto según necesites)
            // Por ahora usaremos el modeloSeleccionado para decidir entre openai o claude
            $model = 'openai'; // Por defecto openai
            if ($this->modeloSeleccionado === 'claude-3.5-sonnet' || $this->modeloSeleccionado === 'claude-3.5-haiku') {
                $model = 'claude';
            }
            
            // Llamar al servicio de Langchain
            $response = LangchainService::chat($mensaje, $model, $session_id);
            
            if (isset($response['data'])) {
                // Guardar el session_id en la sesión para mantener el contexto
                if (isset($response['session_id'])) {
                    session()->put('langchain_session_id', $response['session_id']);
                }
                
                // Registrar información del request para debugging
                \Log::info('Respuesta exitosa de LangchainService', [
                    'model' => $response['model'] ?? $model,
                    'session_id' => $response['session_id'] ?? 'N/A',
                    'request_id' => $response['request_id'] ?? 'N/A'
                ]);
                
                return ['data' => $response['data']];
            } else {
                // Si hay error, devolver mensaje de fallback
                $error = $response['error'] ?? 'Error desconocido';
                \Log::error('Error en LangchainService', ['error' => $error]);
                return ['data' => "Lo siento, hubo un error al procesar tu solicitud: {$error}"];
            }
        } catch (\Exception $e) {
            \Log::error('Excepción en callLangchainService: ' . $e->getMessage(), [
                'trace' => $e->getTraceAsString()
            ]);
            return ['data' => 'Error al conectar con el servicio. Por favor, intenta nuevamente.'];
        }
    }

    /**
     * Llama al servicio OpenAI para GPT-5
     */
    private function callOpenAi($instruccion, $documento = null)
    {
        try {
            // Preparar el prompt con contexto del documento si existe
            $prompt = $instruccion;
            if ($documento) {
                $contenido = substr($documento->value, 0, 4000); // Limitar contenido
                $prompt = "Contexto del documento '{$documento->name}':\n{$contenido}\n\nConsulta del usuario: {$instruccion}";
            }
            
            // Llamar al servicio OpenAI con GPT-5
            $response = OpenAiService::completions($prompt, 'gpt-4o', 0.7);
            
            if (isset($response['data'])) {
                return $response;
            } else {
                // Si hay error, devolver mensaje de fallback
                $error = $response['error'] ?? 'Error desconocido';
                return ['data' => "Lo siento, hubo un error con GPT-5: {$error}"];
            }
        } catch (\Exception $e) {
            \Log::error('Error en OpenAI GPT-5: ' . $e->getMessage());
            return ['data' => 'Error al conectar con GPT-5. Por favor, intenta nuevamente.'];
        }
    }

    /**
     * Llama al servicio Anthropic para Claude Sonnet
     */
    private function callClaude($instruccion, $documento = null)
    {
        try {
            // Preparar el prompt con contexto del documento si existe
            $prompt = $instruccion;
            if ($documento) {
                $contenido = substr($documento->value, 0, 4000); // Limitar contenido
                $prompt = "Contexto del documento '{$documento->name}':\n{$contenido}\n\nConsulta del usuario: {$instruccion}";
            }
            
            // Llamar al servicio Anthropic con Claude Sonnet
            $response = AnthropicService::TextGeneration($prompt, 'claude-3-5-sonnet-20240620', 0.7);
            
            if (isset($response['data'])) {
                return $response;
            } else {
                // Si hay error, devolver mensaje de fallback
                $error = $response['error'] ?? 'Error desconocido';
                return ['data' => "Lo siento, hubo un error con Claude: {$error}"];
            }
        } catch (\Exception $e) {
            \Log::error('Error en Anthropic Claude: ' . $e->getMessage());
            return ['data' => 'Error al conectar con Claude. Por favor, intenta nuevamente.'];
        }
    }

    /**
     * Simula respuesta de Claude 3.5 Haiku
     */
    private function simularClaudeHaiku($instruccion, $documento = null)
    {
        $contexto = $documento ? " (consultando documento: {$documento->name})" : "";
        
        $respuestas = [
            "¡Hola! Soy Claude 3.5 Haiku, rápido y eficiente. ¿En qué puedo ayudarte?",
            "Como Claude 3.5 Haiku, soy perfecto para respuestas rápidas. ¿Qué necesitas?",
            "Soy Claude 3.5 Haiku, optimizado para velocidad. ¿Cuál es tu consulta?",
            "¡Hola! Soy Claude 3.5 Haiku, tu asistente rápido. ¿Cómo puedo ayudarte?"
        ];
        
        $respuesta = $respuestas[array_rand($respuestas)];
        return ['data' => $respuesta . $contexto];
    }

    public function searchPerplexityFromAssistant(Request $request)
    {
        $query = $request->input('query');

        
        $prompt = <<<EOT
Busca en internet la siguiente información usando Perplexity:
$query
EOT;

        $model = "sonar-reasoning";
        $temperature = 0.7;

        // Llama a tu servicio Perplexity con el prompt modificado
        $response = PerplexityService::ChatCompletions($prompt, $model, $temperature);

        return response()->json([
            'result' => $response['data'],
            'citations' => $response['citations']
        ]);
    }

    /**
     * Quita el documento seleccionado actualmente
     */
    public function quitarDocumento()
    {
        $this->documentoSeleccionado = null;
        $this->documentoInfo = null;
        session()->forget('chat_documento');
        
        // Informar al usuario que se ha quitado el documento
        $this->mensajes[] = [
            'tipo' => 'sistema',
            'texto' => "Has quitado el documento de consulta. Ahora puedes seleccionar otro o continuar con una consulta general."
        ];
        
        // Actualizar la sesión
        session()->put('chat_mensajes', $this->mensajes);
        $this->dispatch('mensajeEnviadoFlotante');
    }

    public function render()
    {
        return view('livewire.chatflotante.chat');
    }
}