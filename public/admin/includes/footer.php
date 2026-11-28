    </section>
</div>

<div id="popup-confirmar" class="scan-popup" style="position:fixed;top:0;left:0;width:100%;height:100%;z-index:99999;" onclick="if(event.target===this)cerrarConfirmacion()">
    <div class="popup-content" style="max-width:85%;width:340px;padding:30px 24px 22px;border-radius:8px;text-align:center;" onclick="event.stopPropagation()">
        <div id="confirm-circle-icon" class="check-icon" style="background:#dc3545;margin-bottom:15px;font-size:32px;line-height:60px;font-weight:bold;color:#fff;margin-left:auto;margin-right:auto;">!</div>
        <h4 id="confirm-titulo" class="popup-text" style="font-size:18px;margin:0 0 10px 0;line-height:1.3;color:var(--primary);"></h4>
        <p id="confirm-mensaje" style="font-size:13.5px;color:#666;margin:0 0 20px 0;line-height:1.45;"></p>
        <div style="display:flex;gap:10px;justify-content:center;">
            <button type="button" id="btn-confirm-cancelar" class="btn" onclick="cerrarConfirmacion()" style="flex:1;padding:10px 14px;font-size:13px;border-radius:4px;background:#e2e8f0;color:#334155;border:1px solid #cbd5e1;font-weight:600;cursor:pointer;">Cancelar</button>
            <button type="button" id="btn-confirm-aceptar" class="btn" style="flex:1;padding:10px 14px;font-size:13px;border-radius:4px;color:#fff;border:none;font-weight:600;cursor:pointer;"></button>
        </div>
    </div>
</div>

<script>
(function() {
    var confirmCallback = null;

    window.mostrarConfirmacion = function(titulo, mensaje, textoBtn, esPeligroso, onAceptar) {
        var elTitulo = document.getElementById('confirm-titulo');
        var elMensaje = document.getElementById('confirm-mensaje');
        var icon = document.getElementById('confirm-circle-icon');
        var btnAceptar = document.getElementById('btn-confirm-aceptar');
        var btnCancelar = document.getElementById('btn-confirm-cancelar');

        if (elTitulo) elTitulo.innerHTML = titulo || 'Confirmación';
        if (elMensaje) elMensaje.innerHTML = mensaje || '¿Estás seguro?';

        if (icon) {
            if (esPeligroso) {
                icon.style.background = '#dc3545';
                icon.style.color = '#fff';
                icon.textContent = '!';
            } else {
                icon.style.background = 'var(--secondary)';
                icon.style.color = 'var(--primary)';
                icon.textContent = '?';
            }
        }

        if (btnAceptar) {
            btnAceptar.textContent = textoBtn || 'Aceptar';
            btnAceptar.style.backgroundColor = esPeligroso ? '#dc3545' : 'var(--primary)';
        }

        if (btnCancelar) {
            btnCancelar.style.display = 'inline-block';
        }

        confirmCallback = onAceptar;
        var p = document.getElementById('popup-confirmar');
        if (p) p.classList.add('show');
    };

    window.cerrarConfirmacion = function() {
        var p = document.getElementById('popup-confirmar');
        if (p) p.classList.remove('show');
        confirmCallback = null;
    };

    document.getElementById('btn-confirm-aceptar')?.addEventListener('click', function() {
        var cb = confirmCallback;
        cerrarConfirmacion();
        if (typeof cb === 'function') cb();
    });

    window.confirmarAccion = function(event, options) {
        if (event) {
            event.preventDefault();
            event.stopPropagation();
        }
        var titulo = options.titulo || 'Confirmar';
        var mensaje = options.mensaje || '';
        var textoBtn = options.textoBoton || 'Aceptar';
        var esPeligroso = options.tipo !== 'primary';
        var url = options.url;

        mostrarConfirmacion(titulo, mensaje, textoBtn, esPeligroso, function() {
            if (options.onConfirm) {
                options.onConfirm();
            } else if (url) {
                window.location.href = url;
            }
        });
        return false;
    };

    window.confirmarFormulario = function(event, form, options) {
        if (event) {
            event.preventDefault();
            event.stopPropagation();
        }
        options = options || {};
        var titulo = options.titulo || 'Confirmar';
        var mensaje = options.mensaje || '';
        var textoBtn = options.textoBoton || 'Aceptar';
        var esPeligroso = options.tipo !== 'primary';

        mostrarConfirmacion(titulo, mensaje, textoBtn, esPeligroso, function() {
            form.submit();
        });
        return false;
    };

    window.mostrarAlerta = function(mensaje, titulo) {
        var elTitulo = document.getElementById('confirm-titulo');
        var elMensaje = document.getElementById('confirm-mensaje');
        var icon = document.getElementById('confirm-circle-icon');
        var btnAceptar = document.getElementById('btn-confirm-aceptar');
        var btnCancelar = document.getElementById('btn-confirm-cancelar');

        if (elTitulo) elTitulo.innerHTML = titulo || 'Atención';
        if (elMensaje) elMensaje.innerHTML = mensaje;

        if (icon) {
            icon.style.background = 'var(--secondary)';
            icon.style.color = 'var(--primary)';
            icon.textContent = '!';
        }

        if (btnAceptar) {
            btnAceptar.textContent = 'Entendido';
            btnAceptar.style.backgroundColor = 'var(--primary)';
        }

        if (btnCancelar) {
            btnCancelar.style.display = 'none';
        }

        confirmCallback = null;
        var p = document.getElementById('popup-confirmar');
        if (p) p.classList.add('show');
    };

    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') {
            cerrarConfirmacion();
        }
    });
})();
</script>
</body>
</html>
