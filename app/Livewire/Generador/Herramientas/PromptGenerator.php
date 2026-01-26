<?php

namespace App\Livewire\Generador\Herramientas;

use App\Http\Traits\ValidatesCreditLimit;
use App\Models\Generated;
use App\Services\OpenAiService;
use Livewire\Attributes\Validate;
use Livewire\Attributes\Reactive;
use Livewire\Component;
use Livewire\Attributes\On;
use Illuminate\Support\Facades\Log;

/**
 * Generador de Prompts con IA
 *
 * Permite a los usuarios generar prompts mejorados usando OpenAI Assistant
 * con la opción de incluir documentos Genesis como contexto
 */
class PromptGenerator extends Component
{
    use ValidatesCreditLimit;
    
    protected string $toolName = 'Generador de Prompts';
    
    /** ✅ Account ID recibido del componente padre - Reactive para sincronizar automáticamente */
    #[Reactive]
    public ?int $accountId = null;
    
    /** Texto del prompt inicial */
    #[Validate('nullable|string|min:3')]
    public string $promptText = '';

    /** Estado de procesamiento */
    public bool $isGenerating = false;

    /** Historial de chat */
    public array $chatHistory = [];

    /** Documentos Genesis disponibles */
    public array $documentos = [];

    /** Documento seleccionado */
    public ?string $documentoSeleccionado = null;

    /** Información del documento seleccionado */
    public ?array $documentoInfo = null;

    /** ID del Chat-Prompt de OpenAI para generación de prompts */
    private string $chatPromptId = "pmpt_69554d05263481908663c1ba3d95b26f0f1f0e6e1e403384";
    
    /** Modelo de OpenAI a utilizar */
    private string $model = "gpt-5-mini-2025-08-07"; 

    public function mount()
    {
        // Cargar historial de chat desde la sesión
        $this->chatHistory = session()->get('generador_chat_history', []);
        
        // Cargar documentos Genesis disponibles
        $this->cargarDocumentosGenesis();
        
        Log::info('📝 PromptGenerator montado', [
            'accountId' => $this->accountId
        ]);
    }

    /**
     * ✅ NUEVO: Listener para actualizar cuenta cuando cambia en el padre
     */
    #[On('accountChanged')]
    public function updateAccount(?int $accountId): void
    {
        $this->accountId = $accountId;
        
        Log::info('🔄 Cuenta actualizada en PromptGenerator', [
            'accountId' => $accountId
        ]);
    }

    /**
     * Carga los documentos Genesis disponibles
     */
    public function cargarDocumentosGenesis()
    {
        try {
            $user = auth()->user();
            
            // Crear la consulta base
            $query = Generated::select('id', 'name', 'key', 'account_id', 'created_at', 'status')
                             ->where('key', 'Genesis')
                             ->where('status', 'completed')
                             ->orderBy('created_at', 'desc')
                             ->limit(30);
            
            // Si el usuario es Super Admin o Admin, puede ver todos los documentos
            if ($user->roles->pluck('name')->contains(fn($rol) => in_array($rol, ['Admin', 'Super Admin']))) {
                $documentos = $query->get();
            } else {
                $accountIds = $user->accounts->pluck('id')->toArray();
                $documentos = $query->whereIn('account_id', $accountIds)->get();
            }
            
            // Transformar los datos para el selector
            $this->documentos = $documentos->map(function($doc) {
                return [
                    'id' => $doc->id,
                    'texto' => $doc->name,
                    'fecha' => $doc->created_at->format('d/m/Y')
                ];
            })->toArray();

            Log::info('Documentos Genesis cargados', [
                'count' => count($this->documentos),
                'user_id' => $user->id
            ]);
        } catch (\Exception $e) {
            Log::error('Error cargando documentos Genesis', [
                'error' => $e->getMessage()
            ]);
            $this->documentos = [];
        }
    }

    /**
     * Selecciona un documento Genesis
     */
    public function seleccionarDocumentoGenesis()
    {
        if (!$this->documentoSeleccionado) {
            $this->documentoInfo = null;
            return;
        }

        try {
            $documento = Generated::find($this->documentoSeleccionado);
            
            if ($documento) {
                $user = auth()->user();
                $puedeAcceder = $user->roles->pluck('name')->contains(fn($rol) => in_array($rol, ['Admin', 'Super Admin'])) ||
                               $user->accounts->pluck('id')->contains($documento->account_id);
                
                if ($puedeAcceder) {
                    $this->documentoInfo = [
                        'id' => $documento->id,
                        'name' => $documento->name,
                        'fecha' => $documento->created_at->format('d/m/Y'),
                        'contenido' => $documento->value
                    ];

                    Log::info('Documento Genesis seleccionado', [
                        'documentoId' => $documento->id,
                        'documentoName' => $documento->name,
                        'contenidoLength' => strlen($documento->value ?? '')
                    ]);
                } else {
                    $this->documentoInfo = null;
                    Log::warning('Usuario sin permisos para acceder al documento Genesis', [
                        'documentoId' => $documento->id,
                        'userId' => $user->id
                    ]);
                }
            } else {
                $this->documentoInfo = null;
            }
        } catch (\Exception $e) {
            Log::error('Error seleccionando documento Genesis', [
                'documentoId' => $this->documentoSeleccionado,
                'error' => $e->getMessage()
            ]);
            $this->documentoInfo = null;
        }
    }

    /**
     * Quita el documento Genesis seleccionado
     */
    public function quitarDocumentoGenesis()
    {
        $this->documentoSeleccionado = null;
        $this->documentoInfo = null;
    }

    /**
     * Genera un prompt mejorado
     */
    public function generate(): void
    {
        // Validación personalizada: debe haber al menos una instrucción o un documento Genesis
        if (empty(trim($this->promptText)) && empty($this->documentoSeleccionado)) {
            $this->addError('promptText', 'Debe escribir una instrucción o seleccionar un documento Genesis.');
            return;
        }
        
        // Validar el prompt si no está vacío
        if (!empty(trim($this->promptText))) {
            if (strlen(trim($this->promptText)) < 3) {
                $this->addError('promptText', 'La instrucción debe tener al menos 3 caracteres.');
                return;
            }
        }
        
        Log::info('🚀 Iniciando generación de prompt', [
            'prompt' => !empty($this->promptText) ? substr($this->promptText, 0, 50) . '...' : 'Vacío',
            'hasDocumento' => !is_null($this->documentoSeleccionado),
            'modo' => empty(trim($this->promptText)) ? 'Solo Genesis' : (!empty($this->documentoSeleccionado) ? 'Instrucción + Genesis' : 'Solo instrucción')
        ]);
                
        // 1. ACTIVAR INMEDIATAMENTE el spinner
        $this->isGenerating = true;
        
        Log::info('✅ Estado de generación activado', [
            'isGenerating' => $this->isGenerating
        ]);
        
        // 2. DISPARAR EVENTO para mostrar spinner en frontend
        $this->dispatch('generationStarted');
        
        Log::info('📡 Evento generationStarted disparado al frontend');
        
        // 3. DISPARAR EVENTO para iniciar generación REAL (con delay)
        $this->dispatch('startPromptGeneration', [
            'prompt' => $this->promptText,
            'documento' => $this->documentoSeleccionado
        ]);
        
        Log::info('📡 Evento startPromptGeneration disparado con datos', [
            'prompt' => !empty($this->promptText) ? substr($this->promptText, 0, 50) . '...' : 'Vacío',
            'documento' => $this->documentoSeleccionado
        ]);
    }

    /**
     * Ejecuta la generación real del prompt
     */
    #[On('startPromptGeneration')]
    public function executeGeneration($data): void
    {
        Log::info('🔄 Ejecutando generación real de prompt', [
            'prompt' => substr($data['prompt'], 0, 50) . '...',
            'documento' => $data['documento'],
            'timestamp' => now()->toIso8601String()
        ]);
        
        try {
            // ✅ Validar que haya una cuenta seleccionada
            if (!$this->accountId) {
                $errorMessage = 'Debes seleccionar una cuenta antes de generar prompts';
                $this->addError('promptText', $errorMessage);
                
                $this->dispatch('addErrorToList', 
                    message: $errorMessage, 
                    type: 'validation', 
                    tool: 'prompt-generator'
                );
                
                $this->dispatch('generationError');
                $this->isGenerating = false;
                return;
            }
            
            // ✅ Validar límite de créditos usando la cuenta del componente
            $this->validateCreditLimit($this->accountId);
            
            $this->generarPromptConOpenAI($data['prompt'], $data['documento']);
        } catch (\App\Exceptions\CreditLimitExceededException $e) {
            Log::warning('Límite de créditos excedido en Generador de Prompts', [
                'message' => $e->getMessage(),
                'accountId' => $accountId ?? null
            ]);
            
            $this->addError('promptText', $e->getMessage());
            
            // Enviar error al componente principal
            $this->dispatch('addErrorToList', 
                message: $e->getMessage(), 
                type: 'system', 
                tool: 'prompt-generator'
            );
            
            $this->dispatch('generationError');
            $this->isGenerating = false;
        } catch (\Exception $e) {
            Log::error('💥 Error en Generador de Prompts', [
                'prompt' => substr($data['prompt'], 0, 50) . '...',
                'accountId' => $accountId ?? null,
                'error' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'trace' => $e->getTraceAsString()
            ]);
            
            $errorMessage = 'Ha ocurrido un error al generar el prompt. Por favor, intenta nuevamente.';
            $this->addError('promptText', $errorMessage);
            
            // Enviar error al componente principal
            $this->dispatch('addErrorToList', 
                message: $errorMessage, 
                type: 'system', 
                tool: 'prompt-generator'
            );
            
            $this->dispatch('generationError');
            $this->isGenerating = false;
        }
    }

    /**
     * Genera el prompt usando OpenAI Chat-Prompt (nuevo formato)
     */
    private function generarPromptConOpenAI(string $promptCompleto, ?string $documento): void
    {
        Log::info('🎨 Iniciando generación con OpenAI Chat-Prompt', [
            'prompt' => !empty($promptCompleto) ? substr($promptCompleto, 0, 50) . '...' : 'Vacío',
            'hasDocumento' => !is_null($documento)
        ]);

        try {
            // Construir el prompt final concatenando instrucción + documento
            $promptFinal = '';
            $modo = '';
            
            // 1. Si hay instrucción del usuario, usarla como base
            if (!empty(trim($promptCompleto))) {
                $promptFinal = trim($promptCompleto);
                $modo = 'Instrucción';
            }
            
            // 2. Si hay documento Genesis, agregarlo
            $documentoInfo = null;
            if ($documento) {
                $documentoInfo = Generated::find($documento);

                if ($documentoInfo && $documentoInfo->value) {
                    if (!empty($promptFinal)) {
                        // Si hay instrucción + documento, combinarlos
                        $promptFinal .= "\n\n--- Contenido de referencia (Documento Genesis) ---\n\n" . $documentoInfo->value;
                        $modo = 'Instrucción + Genesis';
                    } else {
                        // Si solo hay documento, usarlo como base
                        $promptFinal = "Genera un prompt optimizado basado en el siguiente contenido:\n\n" . $documentoInfo->value;
                        $modo = 'Solo Genesis';
                    }
                    
                    Log::info('📄 Documento Genesis procesado', [
                        'documentoId' => $documento,
                        'documentoName' => $documentoInfo->name,
                        'contenidoLength' => strlen($documentoInfo->value),
                        'modo' => $modo
                    ]);
                }
            }
            
            // 3. Si no hay nada (por seguridad, aunque la validación debería evitarlo)
            if (empty($promptFinal)) {
                $promptFinal = 'Genera un prompt optimizado para uso general';
                $modo = 'Default';
            }
            
            // Preparar variables del chat-prompt (UNA SOLA VARIABLE)
            $variables = [
                'userinput' => $promptFinal
            ];
            
            Log::info('📝 Prompt final construido', [
                'modo' => $modo,
                'length' => strlen($promptFinal),
                'preview' => substr($promptFinal, 0, 100) . '...'
            ]);

            // Configuración del chat-prompt (NUEVO FORMATO)
            $options = [
                // 'model' => $this->model,
                'prompt' => [
                    'id' => $this->chatPromptId,
                    'variables' => $variables
                ],
                'tools' => [], // Sin file_search por ahora, agregar si se necesita
                'background' => false,
            ];

            Log::info('📤 Enviando request a OpenAI', [
                'model' => $this->model,
                'promptId' => $this->chatPromptId,
                'variables' => array_keys($variables)
            ]);

            // Llamar al servicio de OpenAI con el nuevo método
            $response = OpenAiService::createModelResponse($options);

            Log::info('📡 Respuesta de OpenAiService::createModelResponse', [
                'hasError' => isset($response['error']),
                'hasData' => isset($response['data']),
                'responseKeys' => array_keys($response)
            ]);

            if (isset($response['data'])) {
                // Log del ID de respuesta (si existe)
                $responseId = $response['data']['id'] ?? null;
                if ($responseId) {
                    Log::info('ID de respuesta OpenAI (Generador de Prompts)', [
                        'response_id' => $responseId
                    ]);
                }
                
                // Log del objeto usage y registro de tokens
                if (isset($response['data']['usage'])) {
                    $usage = $response['data']['usage'];
                    $inputTokens = $usage['input_tokens'] ?? 0;
                    $outputTokens = $usage['output_tokens'] ?? 0;
                    
                    Log::info('Usage tokens OpenAI (Generador de Prompts)', [
                        'response_id' => $responseId,
                        'usage' => $usage
                    ]);
                    
                    // Registrar el uso en la base de datos
                    if ($inputTokens > 0 || $outputTokens > 0) {
                        try {
                            // ✅ Usar accountId del componente
                            \App\Supports\CostCalculationService::trackUsage(
                                $this->accountId,
                                auth()->id(),
                                $this->model,
                                [
                                    'tokens' => [
                                        'input' => $inputTokens,
                                        'output' => $outputTokens
                                    ]
                                ],
                                null,
                                'Generador de Prompts',
                                $responseId,
                                null, // generated_id (se puede agregar si se guarda el resultado)
                                'generatePrompt',
                                'openai'
                            );
                            Log::info('✅ Uso registrado exitosamente en Generador de Prompts');
                        } catch (\Exception $e) {
                            Log::error('Error al registrar uso en Generador de Prompts', [
                                'error' => $e->getMessage(),
                                'trace' => $e->getTraceAsString()
                            ]);
                            // No lanzamos la excepción para no interrumpir el flujo
                        }
                    }
                }
                
                // Extraer respuesta final del nuevo formato
                $textoGenerado = '';
                if (isset($response['data']['output']) && is_array($response['data']['output'])) {
                    foreach ($response['data']['output'] as $block) {
                        if (
                            ($block['type'] === 'message' || $block['type'] === 'assistant') &&
                            isset($block['content'][0]['text'])
                        ) {
                            $textoGenerado = $block['content'][0]['text'];
                            break;
                        }
                    }
                }

                if (empty($textoGenerado)) {
                    throw new \Exception('No se pudo extraer el texto generado de la respuesta de OpenAI');
                }

                // Agregar al historial de chat local
                $this->chatHistory[] = [
                    'tipo' => 'sistema',
                    'contenido' => $textoGenerado,
                    'tiempo' => now()->format('H:i')
                ];

                // Guardar en sesión
                session()->put('generador_chat_history', $this->chatHistory);

                // Agregar al historial principal del generador
                $this->dispatch('addToHistory', 
                    type: 'prompt/generate', 
                    prompt: !empty(trim($this->promptText)) ? $this->promptText : 'Solo documento Genesis',
                    generatedPrompt: $textoGenerado,
                    documento: $this->documentoSeleccionado,
                    model: 'OpenAI Chat-Prompt (' . $this->model . ')',
                    date: now()->toIso8601String()
                );

                Log::info('✅ Prompt generado exitosamente', [
                    'textoLength' => strlen($textoGenerado),
                    'chatHistoryCount' => count($this->chatHistory),
                    'model' => $this->model
                ]);

                // Disparar evento de finalización
                $this->dispatch('generationCompleted');
                
                // Disparar evento para actualizar historial
                $this->dispatch('historialActualizado');

            } elseif (isset($response['error'])) {
                Log::error('❌ Error en OpenAI Chat-Prompt', [
                    'error' => $response['error']
                ]);
                
                $errorMessage = 'Error generando prompt: ' . $response['error'];
                $this->addError('promptText', $errorMessage);
                
                $this->dispatch('addErrorToList', 
                    message: $errorMessage, 
                    type: 'generation', 
                    tool: 'prompt-generator'
                );
                
                $this->dispatch('generationError');
            }

        } catch (\Exception $e) {
            Log::error('💥 Error en generarPromptConOpenAI', [
                'prompt' => substr($promptCompleto, 0, 50) . '...',
                'error' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'trace' => $e->getTraceAsString()
            ]);
            
            $errorMessage = 'Error generando prompt: ' . $e->getMessage();
            $this->addError('promptText', $errorMessage);
            
            $this->dispatch('addErrorToList', 
                message: $errorMessage, 
                type: 'system', 
                tool: 'prompt-generator'
            );
            
            $this->dispatch('generationError');
        } finally {
            $this->isGenerating = false;
            Log::info('🏁 Finalizando generarPromptConOpenAI', [
                'isGenerating' => $this->isGenerating
            ]);
        }
    }

    /**
     * Limpia el historial de chat
     */
    public function limpiarHistorial(): void
    {
        $this->chatHistory = [];
        session()->forget('generador_chat_history');
        
        Log::info('🧹 Historial de chat limpiado');
        
        $this->dispatch('historialActualizado');
    }

    /**
     * Carga un prompt desde el historial para editar
     */
    #[On('loadPromptFromHistory')]
    public function loadPromptFromHistory($promptData): void
    {
        Log::info('📝 Cargando prompt desde historial', [
            'prompt' => substr($promptData['prompt'], 0, 50) . '...'
        ]);
        
        $this->promptText = $promptData['prompt'];
        
        if (isset($promptData['documento'])) {
            $this->documentoSeleccionado = $promptData['documento'];
            $this->seleccionarDocumentoGenesis();
        }
    }

    public function render()
    {
        return view('livewire.generador.herramientas.prompt-generator');
    }
}
