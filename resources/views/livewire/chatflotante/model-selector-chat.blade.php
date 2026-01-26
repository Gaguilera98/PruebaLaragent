<div class="relative">
    <style>
        /* Estilos específicos para el chat */
        .chat-model-selector {
            position: relative;
            z-index: 10;
        }
        
        .chat-model-dropdown {
            position: absolute;
            bottom: 100%;
            left: 0;
            right: 0;
            margin-bottom: 8px;
            z-index: 50;
        }
        
        /* Tooltip adaptado para el chat */
        .chat-tooltip {
            visibility: hidden;
            opacity: 0;
            position: absolute;
            z-index: 60;
            background-color: #000000;
            color: white;
            padding: 8px 12px;
            border-radius: 6px;
            border: 1px solid #404040;
            font-size: 12px;
            line-height: 1.3;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.3);
            transition: opacity 0.2s, visibility 0.2s;
            width: 200px;
            right: 100%;
            top: 50%;
            transform: translateY(-50%);
            margin-right: 8px;
        }
        
        .chat-tooltip::after {
            content: "";
            position: absolute;
            top: 50%;
            left: 100%;
            transform: translateY(-50%);
            border: 4px solid transparent;
            border-left-color: #000000;
        }
        
        .model-item:hover .chat-tooltip {
            visibility: visible;
            opacity: 1;
        }
        
        /* Responsive para móviles */
        @media (max-width: 768px) {
            .chat-tooltip {
                right: auto;
                left: 50%;
                top: auto;
                bottom: 100%;
                transform: translateX(-50%);
                margin-right: 0;
                margin-bottom: 8px;
            }
            
            .chat-tooltip::after {
                right: auto;
                left: 50%;
                top: 100%;
                bottom: auto;
                transform: translateX(-50%);
                border-left-color: transparent;
                border-top-color: #000000;
            }
        }
    </style>

    <div class="chat-model-selector">
        <!-- Botón del selector -->
        <button 
            wire:click="toggleDropdown" 
            class="flex items-center justify-between gap-2 bg-white hover:bg-gray-50 border border-gray-300 rounded-lg px-3 py-2 text-xs font-medium text-gray-800 shadow-sm w-full min-w-[120px]"
        >
            <div class="flex items-center">
                <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4 mr-1 text-blue-600" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z" />
                </svg>
                <span class="truncate">{{ $this->getModelName($selected) }}</span>
            </div>
            <svg xmlns="http://www.w3.org/2000/svg" class="h-3 w-3 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
            </svg>
        </button>

        <!-- Dropdown -->
        @if($isOpen)
        <div 
            @click.away="$wire.isOpen = false" 
            class="chat-model-dropdown bg-white border border-gray-200 rounded-lg p-3 shadow-lg"
        >
            <div class="text-center mb-2 text-gray-600 font-medium text-xs">{{ $title }}</div>
            <div class="space-y-1 max-h-48 overflow-y-auto">
                @foreach($models as $key => $modelInfo)
                    <div class="model-item relative" x-data="{ showTooltip: false }">
                        <div class="flex items-center">
                            <button 
                                wire:click="cambiarModelo('{{ $key }}')" 
                                class="flex-1 flex items-center justify-between px-2 py-1.5 rounded text-xs {{ $selected === $key ? 'bg-black text-white' : 'bg-gray-100 hover:bg-gray-200 text-gray-800' }}"
                            >
                                <div class="flex items-center space-x-1">
                                    <span class="font-medium truncate">{{ $this->getModelName($key) }}</span>
                                </div>
                                <div class="flex items-center space-x-1">
                                    @if($selected === $key)
                                        <svg xmlns="http://www.w3.org/2000/svg" class="h-3 w-3" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
                                        </svg>
                                    @endif
                                </div>
                            </button>
                            @if($this->hasDetailedInfo($key))
                                <!-- Botón de información -->
                                <button 
                                    @click="showTooltip = !showTooltip" 
                                    class="ml-1 p-1 rounded text-gray-600 hover:text-gray-800 hover:bg-gray-50"
                                >
                                    <svg xmlns="http://www.w3.org/2000/svg" class="h-3 w-3" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                                    </svg>
                                </button>
                            @endif
                        </div>

                        @if($this->hasDetailedInfo($key))
                            <!-- Tooltip con información detallada -->
                            <div 
                                class="chat-tooltip"
                                :class="showTooltip ? 'show' : ''"
                                @click.away="showTooltip = false"
                            >
                                <div class="space-y-1">
                                    <div class="border-b border-gray-500 pb-1">
                                        <h4 class="font-semibold text-white text-xs">{{ $modelInfo['name'] }}</h4>
                                        <div class="flex items-center justify-between mt-1">
                                            <span class="text-white font-medium text-xs">{{ $modelInfo['price'] }} {{ $modelInfo['priceUnit'] }}</span>
                                            <span class="text-xs px-1 py-0.5 bg-gray-700 text-white rounded">{{ $modelInfo['speed'] }}</span>
                                        </div>
                                    </div>
                                    
                                    <div>
                                        <p class="text-gray-300 text-xs mb-1">{{ $modelInfo['description'] }}</p>
                                        
                                        <div class="mb-1">
                                            <span class="text-xs font-medium text-gray-400">Mejor para:</span>
                                            <p class="text-xs text-gray-300">{{ $modelInfo['bestFor'] }}</p>
                                        </div>

                                        <div>
                                            <span class="text-xs font-medium text-gray-400">Calidad:</span>
                                            <span class="text-xs text-gray-300">{{ $modelInfo['quality'] }}</span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        @endif
                    </div>
                @endforeach
            </div>
        </div>
        @endif
    </div>
</div>
