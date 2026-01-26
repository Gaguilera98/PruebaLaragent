<div style="position: fixed; bottom: 1.5rem; right: 1.5rem; z-index: 9999;" 
     x-data="chatKitManager()" 
     x-init="init()">
    
    <!-- Botón flotante -->
    <button
        wire:click="toggleChat"
        class="bg-white p-2 shadow-lg rounded-full border hover:scale-105 transition-transform"
        title="Abrir asistente"
    >
        💬
    </button>

    @if ($abierto)
        <div
            x-data="{ show: false }"
            x-init="setTimeout(() => show = true, 50)"
            x-show="show"
            x-transition:enter="transition ease-out duration-300"
            x-transition:enter-start="opacity-0 scale-95 translate-y-4"
            x-transition:enter-end="opacity-100 scale-100 translate-y-0"
            x-transition:leave="transition ease-in duration-200"
            x-transition:leave-start="opacity-100 scale-100 translate-y-0"
            x-transition:leave-end="opacity-0 scale-95 translate-y-4"
            class="mt-3 bg-white rounded-xl shadow-xl border border-gray-200 flex flex-col"
            style="width: 400px; height: 600px;"
        >
            <!-- Encabezado -->
            <div class="flex items-center justify-between p-3 bg-gray-100 border-b">
                <h2 class="text-sm font-semibold text-gray-700">Asistente IA</h2>
                <button wire:click="toggleChat" class="text-gray-500 hover:text-gray-700">✖</button>
            </div>

            <!-- ChatKit -->
            <div class="flex-1 bg-gray-50 relative">
                <div x-show="$store.chatkit.loading" class="absolute inset-0 flex items-center justify-center bg-gray-50 z-10">
                    <div class="flex flex-col items-center gap-2">
                        <svg class="animate-spin h-8 w-8 text-gray-600" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                        </svg>
                        <span class="text-sm text-gray-600">Cargando asistente...</span>
                    </div>
                </div>
                <openai-chatkit 
                    id="openai-chatkit-instance" 
                    style="height:560px;width:100%;"
                    x-show="!$store.chatkit.loading">
                </openai-chatkit>
            </div>
        </div>
    @endif

    @push('scripts')
    <script>
        // Store global de Alpine para ChatKit
        document.addEventListener('alpine:init', () => {
            Alpine.store('chatkit', {
                initialized: false,
                loading: false,
                instance: null
            });
        });

        function chatKitManager() {
            const UUID_KEY = 'chatkit_user_uuid'; // UUID permanente
            const SECRET_KEY = 'chatkit_client_secret';
            const SECRET_EXPIRY_KEY = 'chatkit_secret_expiry';
            const SECRET_TTL = 50 * 60 * 1000; // 50 minutos (antes de 1 hora que es el máximo de OpenAI)

            return {
                generateUUID() {
                    return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, c => {
                        const r = Math.random() * 16 | 0;
                        const v = (c === 'x') ? r : (r & 0x3 | 0x8);
                        return v.toString(16);
                    });
                },

                getOrCreateUUID() {
                    let uuid = localStorage.getItem(UUID_KEY);
                    if (!uuid) {
                        uuid = this.generateUUID();
                        localStorage.setItem(UUID_KEY, uuid);
                        console.log('UUID creado:', uuid);
                    }
                    return uuid;
                },

                isSecretExpired() {
                    const expiry = localStorage.getItem(SECRET_EXPIRY_KEY);
                    if (!expiry) return true;
                    return Date.now() >= parseInt(expiry);
                },

                getCachedSecret() {
                    if (this.isSecretExpired()) {
                        this.clearSecret();
                        return null;
                    }
                    return localStorage.getItem(SECRET_KEY);
                },

                saveSecret(secret) {
                    const expiry = Date.now() + SECRET_TTL;
                    localStorage.setItem(SECRET_KEY, secret);
                    localStorage.setItem(SECRET_EXPIRY_KEY, expiry.toString());
                    console.log('Secret guardado, expira en:', new Date(expiry).toLocaleString());
                },

                clearSecret() {
                    localStorage.removeItem(SECRET_KEY);
                    localStorage.removeItem(SECRET_EXPIRY_KEY);
                },

                async fetchNewSecret() {
                    const uuid = this.getOrCreateUUID();
                    console.log('Solicitando nuevo client_secret para UUID:', uuid);

                    try {
                        const response = await fetch('/api/chat-kit', {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                            },
                            body: JSON.stringify({ user_id: uuid })
                        });

                        if (!response.ok) {
                            const error = await response.json();
                            console.error('Error al obtener client_secret:', error);
                            throw new Error(error.message || `Error ${response.status}`);
                        }

                        const data = await response.json();
                        
                        if (!data.client_secret) {
                            throw new Error('No se recibió client_secret del servidor');
                        }

                        this.saveSecret(data.client_secret);
                        return data.client_secret;

                    } catch (error) {
                        console.error('Error en fetchNewSecret:', error);
                        throw error;
                    }
                },

                async initializeChatKit() {
                    const store = Alpine.store('chatkit');
                    
                    if (store.initialized) {
                        console.log('ChatKit ya está inicializado');
                        return;
                    }

                    const chatkit = document.getElementById('openai-chatkit-instance');
                    if (!chatkit || !chatkit.setOptions) {
                        console.error('Elemento ChatKit no encontrado o no está listo');
                        setTimeout(() => this.initializeChatKit(), 200);
                        return;
                    }

                    store.loading = true;
                    const manager = this;

                    try {
                        chatkit.setOptions({
                            api: {
                                async getClientSecret(currentClientSecret) {
                                    console.log('getClientSecret llamado, currentSecret:', !!currentClientSecret);
                                    
                                    // Si nos pasan un secret y no está expirado, usarlo
                                    if (currentClientSecret && !manager.isSecretExpired()) {
                                        manager.saveSecret(currentClientSecret);
                                        return currentClientSecret;
                                    }

                                    // Intentar usar el secret del cache
                                    const cachedSecret = manager.getCachedSecret();
                                    if (cachedSecret) {
                                        console.log('Usando secret del cache');
                                        return cachedSecret;
                                    }

                                    // Si no hay cache válido, solicitar uno nuevo
                                    console.log('Solicitando nuevo secret...');
                                    return await manager.fetchNewSecret();
                                }
                            },
                            theme: {
                                colorScheme: 'dark',
                            },
                            locale: 'es',
                            startScreen: {
                                greeting: '¿Alguna pregunta?',
                                prompts: [
                                    { label: '¿Qué es Goda-ai?', prompt: 'Explícame qué es Goda-ai.' }
                                ],
                            },
                        });

                        store.initialized = true;
                        store.instance = chatkit;
                        console.log('ChatKit inicializado correctamente');

                    } catch (error) {
                        console.error('Error al inicializar ChatKit:', error);
                    } finally {
                        setTimeout(() => {
                            store.loading = false;
                        }, 500);
                    }
                },

                init() {
                    // Escuchar evento de Livewire cuando se abre el chat
                    Livewire.on('chatOpened', () => {
                        console.log('Chat abierto, inicializando ChatKit...');
                        // Esperar un momento a que el DOM se renderice
                        setTimeout(() => this.initializeChatKit(), 100);
                    });

                    // Si el chat ya está abierto al cargar
                    @if($abierto)
                        console.log('Chat ya estaba abierto al cargar la página');
                        setTimeout(() => this.initializeChatKit(), 200);
                    @endif
                }
            };
        }
    </script>
    @endpush
</div>
