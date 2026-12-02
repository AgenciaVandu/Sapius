// Student Global Security Script (Legacy Production)
(function () {
    const registerStrikeEndpoint = window.sapiusRoutes?.registerStrike || '/alumno/register-strike';
    const lockedUrl = window.sapiusRoutes?.locked || '/alumno/cuenta-bloqueada';
    let isWarningActive = false;
    const maxStrikes = 100;
    let isBlocked = false;

    function getCsrfToken() {
        return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
    }

    function detectClient() {
        const ua = (navigator.userAgent || '').toLowerCase();
        return (ua.includes('electron') || Boolean(window.electronAPI)) ? 'Electron' : 'Web';
    }

    function detectOS() {
        const p = (navigator.platform || navigator.userAgent || '').toLowerCase();
        if (p.includes('win')) return 'Windows';
        if (p.includes('mac')) return 'macOS';
        if (p.includes('linux')) return 'Linux';
        return 'Unknown';
    }

    function formatKeyLabel(key, code) {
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

    function describeKeyEvent(eventObj, fallbackCombo) {
        if (!eventObj) {
            return fallbackCombo ? { combo: fallbackCombo } : {};
        }

        if (typeof eventObj.key !== 'undefined' && typeof eventObj.preventDefault === 'function') {
            const modifiers = [];
            const isAltGraph =
                (typeof eventObj.getModifierState === 'function' && eventObj.getModifierState('AltGraph')) ||
                (eventObj.ctrlKey && eventObj.altKey);

            if (isAltGraph) {
                modifiers.push('AltGr');
            } else {
                if (eventObj.ctrlKey) modifiers.push('Ctrl');
                if (eventObj.altKey) modifiers.push('Alt');
            }
            if (eventObj.shiftKey) modifiers.push('Shift');
            if (eventObj.metaKey) modifiers.push(detectOS() === 'macOS' ? 'Cmd' : 'Win');

            const isModifierOnly = ['Shift', 'Control', 'Alt', 'AltGraph', 'Meta', 'OS'].includes(eventObj.key);
            const keyLabel = formatKeyLabel(eventObj.key, eventObj.code || '');
            const parts = modifiers.slice();

            if (isModifierOnly) {
                return {
                    key: eventObj.key,
                    code: eventObj.code || null,
                    modifiers: modifiers,
                    combo: modifiers.length > 1 ? modifiers.join(' + ') : keyLabel,
                    event_type: eventObj.type || 'keydown'
                };
            }

            if (keyLabel && !parts.includes(keyLabel)) {
                parts.push(keyLabel);
            }

            return {
                key: eventObj.key,
                code: eventObj.code || null,
                modifiers: modifiers,
                combo: parts.join(' + ') || fallbackCombo || null,
                event_type: eventObj.type || 'keydown'
            };
        }

        if (eventObj.type) {
            const map = {
                contextmenu: 'Clic Derecho',
                copy: 'Copiar',
                cut: 'Cortar',
                paste: 'Pegar'
            };
            return {
                combo: fallbackCombo || map[eventObj.type] || null,
                event_type: eventObj.type
            };
        }

        return eventObj;
    }

    function resolveContext(overrides) {
        const base = window.sapiusSecurityContext || {};
        const pageTitleEl = document.querySelector('.page-title');
        const inferredScreen = base.screen || (pageTitleEl ? pageTitleEl.textContent.trim() : null) || document.title || 'Plataforma Alumno';

        return Object.assign({
            screen: inferredScreen,
            screen_type: base.screen_type || 'panel',
            course: base.course || null,
            resource: base.resource || null,
            location_detail: typeof base.getLocationDetail === 'function' ? base.getLocationDetail() : (base.location_detail || null),
            url: window.location.pathname + window.location.search,
            client: detectClient(),
            os: detectOS()
        }, overrides || {});
    }

    function buildPayload(action, summary, eventObj, overrides) {
        const keyMeta = describeKeyEvent(eventObj);
        const ctx = resolveContext(overrides);

        return Object.assign({
            action: action,
            details: summary || action,
            reason: summary || action,
            key: keyMeta.key || null,
            code: keyMeta.code || null,
            combo: keyMeta.combo || null,
            modifiers: keyMeta.modifiers || [],
            event_type: keyMeta.event_type || null
        }, ctx);
    }

    window.SapiusSecurity = {
        describeKeyEvent: describeKeyEvent,
        detectClient: detectClient,
        detectOS: detectOS,
        resolveContext: resolveContext,
        buildPayload: buildPayload
    };

    function registerGlobalPanelStrike(reason, summary, eventObj) {
        if (window.sapiusCustomSecurityActive || isWarningActive || isBlocked) return;
        isWarningActive = true;

        const overlay = document.getElementById('warning-overlay');
        const contador = document.getElementById('contador-intentos');
        const msg = document.getElementById('strike-msg') || (contador ? contador : null);

        const payload = buildPayload(reason, summary || reason, eventObj);

        fetch(registerStrikeEndpoint, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': getCsrfToken(),
                'Accept': 'application/json'
            },
            body: JSON.stringify(payload)
        })
            .then(response => {
                const contentType = response.headers.get("content-type");
                if (contentType && contentType.indexOf("application/json") !== -1) {
                    return response.json();
                } else {
                    return response.text().then(text => {
                        throw new Error("Server response was not JSON: " + text.substring(0, 100));
                    });
                }
            })
            .then(data => {
                if (msg && overlay) {
                    const currentScore = Math.min(data.strikes || 0, 100);
                    if (msg.id === 'contador-intentos') {
                        msg.textContent = `Nivel de Riesgo: ${currentScore}% — ${currentScore < 100 ? 'Evite acciones indebidas' : '⚠️ Cuenta Bloqueada'}`;
                    } else {
                        msg.textContent = `Advertencia: Nivel de Riesgo ${currentScore}%`;
                    }
                    overlay.style.display = 'flex';
                }

                if (data.status === 'blocked' || (data.strikes && data.strikes >= maxStrikes)) {
                    isBlocked = true;
                    setTimeout(() => {
                        window.location.href = lockedUrl;
                    }, 2000);
                } else {
                    setTimeout(() => {
                        if (overlay) overlay.style.display = 'none';
                        isWarningActive = false;
                    }, 4000);
                }
            })
            .catch(err => {
                console.error('Error registering strike', err);
                isWarningActive = false;
            });
    }

    function isAllowedInput(target) {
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

    document.addEventListener('contextmenu', function (e) {
        if (window.sapiusCustomSecurityActive) return;
        if (isAllowedInput(e.target)) return true;
        e.preventDefault();
        registerGlobalPanelStrike('Right Click', 'Intento de clic derecho detectado', e);
        return false;
    });

    document.addEventListener('copy', function (e) {
        if (window.sapiusCustomSecurityActive) return;
        if (isAllowedInput(e.target)) return true;
        e.preventDefault();
        registerGlobalPanelStrike('Copy', 'Intento de copiar contenido', e);
    });

    document.addEventListener('cut', function (e) {
        if (window.sapiusCustomSecurityActive) return;
        if (isAllowedInput(e.target)) return true;
        e.preventDefault();
        registerGlobalPanelStrike('Cut', 'Intento de cortar contenido', e);
    });

    document.addEventListener('paste', function (e) {
        if (window.sapiusCustomSecurityActive) return;
        if (isAllowedInput(e.target)) return true;
        e.preventDefault();
        registerGlobalPanelStrike('Paste', 'Intento de pegar contenido', e);
    });

    document.addEventListener('selectstart', function (e) {
        if (window.sapiusCustomSecurityActive) return;
        if (isAllowedInput(e.target)) return true;
        e.preventDefault();
        return false;
    });

    function handleGlobalKey(e) {
        if (window.sapiusCustomSecurityActive) return;

        if (isAllowedInput(e.target)) {
            if (isAllowedStrictKey(e)) {
                return true;
            }
            e.preventDefault();
            e.stopPropagation();
            return false;
        }

        if (['AudioVolumeUp', 'AudioVolumeDown', 'AudioVolumeMute'].includes(e.key)) {
            e.preventDefault();
            registerGlobalPanelStrike('Volume Key', 'Tecla de volumen bloqueada', e);
            return;
        }

        if (e.key === 'PrintScreen' || e.keyCode === 44) {
            e.preventDefault();
            registerGlobalPanelStrike('PrintScreen', 'Intento de captura de pantalla (ImprPant)', e);
            return;
        }

        const isMac = navigator.platform.toUpperCase().indexOf('MAC') >= 0;
        const isCtrlOfTheOS = isMac ? e.metaKey : e.ctrlKey;
        const isShift = e.shiftKey;

        if (e.key === 'Shift' || isShift) {
            e.preventDefault();
            registerGlobalPanelStrike('Restricted Key / Modifier', 'Uso de tecla Shift / modificador bloqueado', e);
            return;
        }

        if (isMac && e.metaKey && e.shiftKey && ['3', '4', '5'].includes(e.key)) {
            e.preventDefault();
            registerGlobalPanelStrike('Mac Screenshot', 'Intento de captura en Mac', e);
            return;
        }

        if (!isMac && e.metaKey && e.shiftKey && (e.key === 's' || e.key === 'S')) {
            e.preventDefault();
            registerGlobalPanelStrike('Snipping Tool', 'Intento de captura con Herramienta de Recortes', e);
            return;
        }

        if (isCtrlOfTheOS && ['p', 's', 'c', 'u'].includes(e.key.toLowerCase())) {
            e.preventDefault();
            registerGlobalPanelStrike(`Shortcut ${e.key}`, `Atajo de teclado bloqueado (${e.key.toUpperCase()})`, e);
            return;
        }

        if (e.key === 'F12') {
            e.preventDefault();
            registerGlobalPanelStrike('F12', 'Intento de abrir consola (F12)', e);
            return;
        }

        if (isCtrlOfTheOS && isShift && ['i', 'j', 'c'].includes(e.key.toLowerCase())) {
            e.preventDefault();
            registerGlobalPanelStrike('DevTools', 'Intento de abrir herramientas de desarrollo', e);
            return;
        }
    }

    document.addEventListener('keydown', handleGlobalKey);
    document.addEventListener('keyup', (e) => {
        if (window.sapiusCustomSecurityActive) return;
        if (e.key === 'PrintScreen' || e.keyCode === 44) {
            e.preventDefault();
        }
    });

    const style = document.createElement('style');
    style.innerHTML = `
        body {
            -webkit-user-select: none;
            -moz-user-select: none;
            -ms-user-select: none;
            user-select: none;
        }
    `;
    document.head.appendChild(style);
})();
