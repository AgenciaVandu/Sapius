<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="utf-8">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Visualizador de archivos Sapius</title>
    <style>
        body {
            margin: 0;
            padding: 0;
            background-color: #f5f5f5;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }

        header {
            background-color: #052443;
            padding: 10px 20px;
            border-bottom: 1px solid #ddd;
            display: flex;
            align-items: center;
            justify-content: space-between;
            /* <-- cambio aquí */
            position: sticky;
            top: 0;
            z-index: 1000;
        }

        header img {
            max-height: 60px;
        }

        .back-button {
            background-color: #ed6a5a;
            color: #ffffff;
            border: 1px solid #ed6a5a;
            padding: 8px 16px;
            font-size: 14px;
            border-radius: 4px;
            cursor: pointer;
            font-weight: bold;
            transition: background-color 0.3s ease, color 0.3s ease;
        }

        .back-button:hover {
            background-color: #f0f0f0;
            border: 1px solid #f0f0f0;
            color: #052443;
        }

        .solid-container {
            background-color: #ffffff;
            height: calc(100vh - 80px);
            /* padding: 10px; */
            box-sizing: border-box;
        }

        #warning-overlay {
            position: fixed;
            top: 0;
            left: 0;
            width: 100vw;
            height: 100vh;
            background-color: #052443;
            color: white;
            z-index: 9999;
            display: flex;
            align-items: center;
            justify-content: center;
            flex-direction: column;
            font-family: Arial, sans-serif;
            text-align: center;
            padding: 20px;
            display: none;
        }

        #warning-overlay img {
            max-width: 200px;
            margin-bottom: 20px;
        }

        #warning-overlay p {
            font-size: 20px;
        }

        @media print {
            body * {
                visibility: hidden !important;
            }

            #warning-overlay,
            #warning-overlay * {
                visibility: visible !important;
            }

            #warning-overlay {
                position: fixed;
                top: 0;
                left: 0;
                width: 100vw;
                height: 100vh;
                background-color: #052443 !important;
                display: flex !important;
                align-items: center;
                justify-content: center;
                flex-direction: column;
                color: white !important;
                font-size: 24px;
            }
        }
    </style>
</head>

<body>

    <header>
        <img src="https://sapius.com.mx/img/logo-sapius.png" alt="Logo Sapius">
        <button onclick="history.back()" class="back-button">Regresar al sitio de cursos</button>
    </header>


    <div class="solid-container"></div>

    <div id="warning-overlay">
        <img src="https://sapius.com.mx/img/logo-sapius.png" alt="Logo Sapius">
        <p>Está prohibido tomar capturas de pantalla o imprimir este contenido.<br>No se permite plagiar esta obra.</p>
        <p id="strike-msg" style="font-weight: bold; font-size: 1.2em; color: #ffeb3b;"></p>
    </div>

    <script src="{{ asset('js/jquery.min.js') }}"></script>
    <script src="{{ asset('js/html2canvas.min.js') }}"></script>
    <script src="{{ asset('js/three.min.js') }}"></script>
    <script src="{{ asset('js/pdf.min.js') }}"></script>
    <script src="{{ asset('js/3dflipbook.js') }}?v=20261202"></script>

    <script>
        var options = {
            pdf: '{{ $file }}',
            pageCallback: function(n) {
                return {
                    type: 'html',
                    src: 'example/' + n + '.html',
                    interactive: true
                };
            },
            controlsProps: {
                downloadURL: '{{ asset('templates/FoxitPdfSdk.pdf') }}',
                actions: {
                    cmdSmartPan: {
                        enabled: false
                    },
                    cmdPan: {
                        enabled: false
                    },
                    cmdZoomIn: {
                        enabled: true
                    },
                    cmdZoomOut: {
                        enabled: true
                    },
                    cmdShare: {
                        enabled: false
                    },
                    cmdPrint: {
                        enabled: false
                    },
                    cmdSave: {
                        enabled: false
                    },
                    cmdFastBackward: {
                        enabled: false
                    }
                }
            },
            template: {
                html: '{{ asset('templates/default-book-view.html') }}',
                styles: ['{{ asset('css/short-black-book-view.css') }}'],
                links: [{
                    rel: 'stylesheet',
                    href: '{{ asset('css/font-awesome.min.css') }}'
                }],
                script: '{{ asset('js/default-book-view.js') }}',
                printStyle: undefined,
                sounds: {
                    startFlip: '{{ asset('sounds/start-flip.mp3') }}',
                    endFlip: '{{ asset('sounds/end-flip.mp3') }}'
                }
            },
            pdfLinks: {
                handler: function(type, destination) {
                    return true;
                }
            },
            autoNavigation: {
                urlParam: 'fb3d-page',
                navigates: 1,
                pageN: undefined
            },
            bookStyle: 'volume'
        };

        var book = $('.solid-container').FlipBook(options);
    </script>


    <!-- Script que define y expone la función de advertencia -->
    <script>
        function showWarning() {
            const warning = document.getElementById('warning-overlay');
            warning.style.display = 'flex';
            setTimeout(() => {
                warning.style.display = 'none';
            }, 5000);
        }

        // Exponer la función globalmente para que pueda ser llamada desde otros contextos
        window.mostrarAdvertenciaCaptura = showWarning;
    </script>

    <!-- Script que detecta teclas y llama a la función de advertencia -->
    <script>
        document.addEventListener("DOMContentLoaded", function() {
            let strikes = 0;
            const maxStrikes = 3;
            let lastStrikeAt = 0;

            function formatGuiaKeyLabel(key, code) {
                if (code === 'ShiftLeft') return 'Shift Izquierdo';
                if (code === 'ShiftRight') return 'Shift Derecho';
                if (code === 'ControlLeft') return 'Ctrl Izquierdo';
                if (code === 'ControlRight') return 'Ctrl Derecho';
                if (code === 'AltLeft') return 'Alt Izquierdo';
                if (code === 'AltRight' || key === 'AltGraph') return 'AltGr';
                if (code === 'MetaLeft' || code === 'OSLeft') return 'Win/Cmd Izq';
                if (code === 'MetaRight' || code === 'OSRight') return 'Win/Cmd Der';
                if (key === 'PrintScreen' || key === 'Snapshot' || code === 'PrintScreen') return 'ImprPant';
                if (key === ' ') return 'Espacio';
                if (key && key.length === 1) return key.toUpperCase();
                return key || code || 'Tecla';
            }

            function describeGuiaKey(e) {
                if (!e || typeof e.key === 'undefined') return {};
                const mods = [];
                if (e.ctrlKey) mods.push('Ctrl');
                if (e.altKey) mods.push('Alt');
                if (e.shiftKey) mods.push('Shift');
                if (e.metaKey) mods.push((navigator.platform || '').toUpperCase().indexOf('MAC') >= 0 ? 'Cmd' : 'Win');
                const isModifierOnly = ['Shift', 'Control', 'Alt', 'AltGraph', 'Meta', 'OS'].includes(e.key);
                const keyLabel = formatGuiaKeyLabel(e.key, e.code || '');
                const parts = mods.slice();
                if (isModifierOnly) {
                    return {
                        key: e.key,
                        code: e.code || null,
                        modifiers: mods,
                        combo: mods.length > 1 ? mods.join(' + ') : keyLabel,
                        event_type: e.type || 'keydown'
                    };
                }
                if (keyLabel && !parts.includes(keyLabel)) parts.push(keyLabel);
                return {
                    key: e.key,
                    code: e.code || null,
                    modifiers: mods,
                    combo: parts.join(' + '),
                    event_type: e.type || 'keydown'
                };
            }

            function getCurrentGuiaPage() {
                try {
                    const inp = document.querySelector('.f3d-page-number, input.inp-page');
                    if (inp && inp.value) return 'Página ' + inp.value;
                } catch (err) {}
                return null;
            }

            function registerStrike(reason, summary, eventObj) {
                const now = Date.now();
                if (now - lastStrikeAt < 1200) return;
                lastStrikeAt = now;

                const msg = document.getElementById('strike-msg');
                const warning = document.getElementById('warning-overlay');
                const keyMeta = eventObj && eventObj.type === 'contextmenu'
                    ? { combo: 'Clic Derecho', event_type: 'contextmenu' }
                    : describeGuiaKey(eventObj);

                const payload = Object.assign({
                    action: reason,
                    details: summary || reason,
                    screen: 'Visor de Guía PDF',
                    screen_type: 'guia',
                    course: @json(isset($course_title) ? $course_title : null),
                    resource: @json(basename(isset($file) ? $file : 'Guía PDF')),
                    location_detail: getCurrentGuiaPage(),
                    url: window.location.pathname + window.location.search,
                    client: (navigator.userAgent || '').toLowerCase().includes('electron') ? 'Electron' : 'Web',
                    os: navigator.platform || 'Unknown'
                }, keyMeta);

                // Call backend first to register and get accurate count
                fetch('{{ route('alumno.register-strike') }}', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
                        },
                        body: JSON.stringify(payload)
                    })
                    .then(response => response.json())
                    .then(data => {
                        console.log(`Strike registered: ${reason}`, data);

                        if (data.status === 'blocked') {
                            msg.textContent =
                                "Has excedido el límite de advertencias. Tu cuenta será bloqueada.";
                            warning.style.display = 'flex';
                            setTimeout(() => {
                                window.location.href = "{{ route('alumno.locked') }}";
                            }, 2000);
                        } else if (data.status === 'warning') {
                            strikes = data.strikes; // Sync local strikes with DB
                            msg.textContent = `Nivel de Riesgo: ${Math.min(strikes, 100)}%`;
                            warning.style.display = 'flex';

                            setTimeout(() => {
                                if (strikes < 100) warning.style.display = 'none';
                            }, 4000);
                        }
                    })
                    .catch(err => console.error(err));
            }

            // Expose for external calls if needed
            window.mostrarAdvertenciaCaptura = (action, summary, eventObj) => registerStrike(
                action || "Restricted Key / Modifier",
                summary || "Tecla bloqueada en visor de guía",
                eventObj
            );

            function isPageInput(target) {
                if (!target) return false;
                const el = target.nodeType === 3 ? target.parentElement : target;
                if (!el || !el.tagName) return false;
                const tag = el.tagName.toUpperCase();
                if (tag === 'INPUT' || tag === 'TEXTAREA' || el.isContentEditable) return true;
                if (el.closest && el.closest('input, textarea, [contenteditable="true"], .interactive-input, .f3d-page-number')) return true;
                return false;
            }

            function isAllowedStrictKey(e) {
                if (/^[0-9]$/.test(e.key)) return true;
                if (e.code && e.code.startsWith('Numpad') && /^[0-9]$/.test(e.key)) return true;
                if (['Backspace', 'Delete', 'Enter'].includes(e.key)) return true;
                return false;
            }

            function handleKeyEvent(e) {
                // Si el evento proviene de una caja de texto/salto de página
                if (isPageInput(e.target)) {
                    // Si es una tecla permitida (0-9, Backspace, Delete, Enter), permitir normalmente
                    if (isAllowedStrictKey(e)) {
                        return true;
                    }
                    // Cualquier otra tecla (Tab, flechas, letras, Shift, Ctrl, Alt, Cmd, etc.) es bloqueada preventivamente
                    e.preventDefault();
                    e.stopPropagation();
                    return false;
                }

                // Windows PrintScreen
                if (e.key === 'PrintScreen' || e.keyCode === 44) {
                    e.preventDefault();
                    if (document.getElementById('warning-overlay').style.display !== 'flex') registerStrike(
                        "PrintScreen", "Intento de captura de pantalla (ImprPant)", e);
                    return;
                }

                const isMac = navigator.platform.toUpperCase().indexOf('MAC') >= 0;
                const isCtrlOfTheOS = isMac ? e.metaKey : e.ctrlKey;
                const isShift = e.shiftKey;

                // Mac Screenshots: Cmd+Shift+3, 4, 5
                if (isMac && e.metaKey && e.shiftKey && ['3', '4', '5'].includes(e.key)) {
                    e.preventDefault();
                    registerStrike("Mac Screenshot", "Intento de captura en Mac", e);
                    return;
                }

                // Block Ctrl/Cmd + P (Print), S (Save), C (Copy)
                if (isCtrlOfTheOS && ['p', 's', 'c', 'u'].includes(e.key.toLowerCase())) {
                    e.preventDefault();
                    registerStrike(`Shortcut ${e.key}`, `Atajo bloqueado (${e.key.toUpperCase()})`, e);
                    return;
                }

                // DevTools F12
                if (e.key === 'F12') {
                    e.preventDefault();
                    registerStrike("F12", "Intento de abrir consola (F12)", e);
                    return;
                }

                // DevTools Ctrl+Shift+I/J/C
                if (isCtrlOfTheOS && isShift && ['i', 'j', 'c'].includes(e.key.toLowerCase())) {
                    e.preventDefault();
                    registerStrike("DevTools", "Intento de abrir herramientas de desarrollo", e);
                    return;
                }
            }

            document.addEventListener('keydown', handleKeyEvent);
            document.addEventListener('keyup', (e) => {
                if (e.key === 'PrintScreen' || e.keyCode === 44) {
                    e.preventDefault();
                    // Avoid double counting if keydown caught it
                }
            });

            // Block Right Click
            document.addEventListener('contextmenu', function(e) {
                e.preventDefault();
                registerStrike("Right Click", "Intento de clic derecho en guía", e);
            });
        });
    </script>

</body>

</html>
