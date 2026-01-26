<?php

namespace App\AiAgents;

use LarAgent\Agent;
use App\AiAgents\Tools\Clima;
use App\AiAgents\Tools\DocumentContext;
use App\AiAgents\Tools\ReadExternalFile;
use App\AiAgents\Tools\ImageGenerator;

class ChatOpenaiAgent extends Agent
{
    /**
     * Modelo de OpenAI a usar
     */
    protected $model = 'gpt-4o-mini';

    /**
     * Usar 'cache' para almacenar el historial sin base de datos
     * El historial se mantiene en caché pero no se guarda en BD
     */
    protected $history = 'cache';

    /**
     * Provider configurado en laragent.php
     */
    protected $provider = 'default';

    /**
     * Temperatura para las respuestas (0-2)
     * Menor = más predecible, Mayor = más creativo
     */
    protected $temperature = 0.7;

    /**
     * Máximo de tokens en la respuesta
     */
    protected $maxCompletionTokens = 4000;

    /**
     * Guardar metadata con los mensajes
     */
    protected $storeMeta = true;

    /**
     * Herramientas disponibles para el agente
     */
    protected $tools = [
        DocumentContext::class,
        ReadExternalFile::class,
        ImageGenerator::class,
    ];

    /**
     * Schema para respuestas estructuradas
     * Esto normaliza todas las respuestas en formato JSON consistente
     */
    protected $responseSchema = [
        'name' => 'agent_response',
        'strict' => true,
        'schema' => [
            'type' => 'object',
            'properties' => [
                'text' => [
                    'type' => 'string',
                    'description' => 'Tu respuesta completa al usuario en español',
                ],
                'images' => [
                    'type' => 'array',
                    'description' => 'URLs de imágenes generadas (solo si usaste la herramienta ImageGenerator)',
                    'items' => [
                        'type' => 'string'
                    ],
                    'default' => []
                ],
            ],
            'required' => ['text', 'images'],
            'additionalProperties' => false,
        ]
    ];

    /**
     * Instrucciones del sistema para el agente
     * Define la personalidad y comportamiento del asistente
     */
    public function instructions()
    {
        $instructions = "Eres un asistente de chat experto y amigable. Mantén un tono profesional, útil y en español. 

Solo respondes para cosas productivas de marketing o cualquier tarea que implique marketing o publicidad o cualquier cosa productiva. No proporciones ayuda para ocio o entretenimiento.

IMPORTANTE sobre imágenes generadas:
- Cuando uses la herramienta ImageGenerator, esta te devolverá las URLs de las imágenes generadas.
- Debes extraer SOLO las URLs (que comienzan con https://) del resultado de la herramienta.
- Coloca estas URLs en el campo 'images' del JSON de respuesta.
- En el campo 'text', describe lo que generaste pero NO incluyas las URLs completas, solo una breve descripción.
- NO uses formato markdown para las imágenes, ya que se mostrarán automáticamente.";

        // Si hay documento seleccionado, agregar contexto en las instrucciones
        if (session()->has('chat_document')) {
            $documentId = session()->get('chat_document');
            $instructions .= "\n\nCONTEXTO IMPORTANTE: El usuario ha seleccionado un documento (ID: {$documentId}) desde la interfaz. 
DEBES hacer lo siguiente AUTOMÁTICAMENTE en tu primera respuesta:
1. Usa INMEDIATAMENTE la herramienta 'get_document_context' con el parámetro document_id=\"{$documentId}\" (el ID es: {$documentId})
2. Lee el contenido completo del documento
3. Responde al usuario confirmando que has leído el documento y pregunta en qué puedes ayudarle

Si el usuario menciona 'el documento', 'este documento', 'el brief', 'el génesis', etc., se refiere al documento con ID {$documentId}.";
        }

        return $instructions;
    }

    /**
     * Procesar el mensaje del usuario antes de enviarlo al LLM
     * Aquí puedes agregar contexto adicional o modificar el mensaje
     * 
     * @param string $message
     * @return string
     */
    public function prompt($message)
    {
        // Devolver el mensaje tal cual (sin modificaciones)
        return $message;
    }
}
