/**
 * Nivel de seguridad de una contraseña (indicador en vivo).
 *
 * Uso: CMG_fuerzaClave('id_input', 'id_contenedor');
 * Pinta en el contenedor una barra de nivel y la lista de recomendaciones, que se
 * marcan mientras el usuario escribe. CMG_claveSegura(v) dice si llega al mínimo
 * exigido, para que la vista no envíe el formulario; el servidor lo vuelve a validar
 * con App\Rules\ClaveSeguraRules, que hace EXACTAMENTE el mismo cálculo: si se cambia
 * uno, cambiar el otro.
 * Sin dependencias: funciona en vistas con layout y en vistas standalone.
 */
(function () {
    if (window.CMG_fuerzaClave) return;

    var REQUISITOS = [
        { clave: 'largo',   texto: 'Al menos 8 caracteres',        prueba: function (v) { return v.length >= 8; } },
        { clave: 'minus',   texto: 'Una letra minúscula',          prueba: function (v) { return /[a-záéíóúñü]/.test(v); } },
        { clave: 'mayus',   texto: 'Una letra mayúscula',          prueba: function (v) { return /[A-ZÁÉÍÓÚÑÜ]/.test(v); } },
        { clave: 'numero',  texto: 'Un número',                    prueba: function (v) { return /\d/.test(v); } },
        { clave: 'simbolo', texto: 'Un símbolo (ej. ! @ # $ % *)', prueba: function (v) { return /[^A-Za-z0-9áéíóúñüÁÉÍÓÚÑÜ\s]/.test(v); } }
    ];

    var NIVELES = [
        { texto: 'Muy débil',  color: 'danger',  ancho: 15 },
        { texto: 'Débil',      color: 'danger',  ancho: 35 },
        { texto: 'Aceptable',  color: 'warning', ancho: 55 },
        { texto: 'Fuerte',     color: 'info',    ancho: 80 },
        { texto: 'Muy fuerte', color: 'success', ancho: 100 }
    ];

    // Claves que se adivinan en segundos aunque cumplan requisitos.
    var COMUNES = ['123456', '12345678', '123456789', 'password', 'contraseña', 'qwerty',
                   'abc123', '111111', '000000', 'admin', 'clave', 'ecuador', 'camagare'];

    function evaluar(v) {
        var cumplidos = {};
        var puntos = 0;
        REQUISITOS.forEach(function (r) {
            cumplidos[r.clave] = r.prueba(v);
            if (cumplidos[r.clave]) puntos++;
        });
        if (v.length >= 12) puntos++;

        var bajo = v.toLowerCase();
        var debil = /^(.)\1+$/.test(v)                    // un solo carácter repetido
            || /^\d+$/.test(v)                            // solo números (cédula, fechas)
            || COMUNES.some(function (c) { return bajo.indexOf(c) !== -1; });
        if (debil) puntos = Math.min(puntos, 1);
        if (v.length < 8) puntos = Math.min(puntos, 2);

        // 0-6 puntos → 0-4 nivel
        var nivel = puntos <= 1 ? 0 : puntos === 2 ? 1 : puntos === 3 ? 2 : puntos <= 5 ? 3 : 4;
        return { nivel: nivel, cumplidos: cumplidos, comun: debil };
    }

    // Mismo mínimo que App\Rules\ClaveSeguraRules::NIVEL_MINIMO (3 = Fuerte).
    window.CMG_CLAVE_NIVEL_MINIMO = 3;
    // true si la clave alcanza el nivel exigido (el servidor recorta espacios igual).
    window.CMG_claveSegura = function (v) {
        return evaluar(String(v || '').trim()).nivel >= window.CMG_CLAVE_NIVEL_MINIMO;
    };

    window.CMG_fuerzaClave = function (idInput, idContenedor) {
        var input = document.getElementById(idInput);
        var cont = document.getElementById(idContenedor);
        if (!input || !cont) return;

        var lista = REQUISITOS.map(function (r) {
            return '<li data-req="' + r.clave + '" class="text-muted">' +
                   '<i class="bi bi-circle me-1"></i>' + r.texto + '</li>';
        }).join('');

        cont.innerHTML =
            '<div class="d-flex align-items-center gap-2 mt-1">' +
                '<div class="progress flex-grow-1" style="height:6px;">' +
                    '<div class="progress-bar" role="progressbar" style="width:0%"></div>' +
                '</div>' +
                '<small class="fw-semibold text-nowrap" data-nivel style="min-width:70px;">&nbsp;</small>' +
            '</div>' +
            '<small class="text-muted d-block">Se exige al menos el nivel <b>Fuerte</b>.</small>' +
            '<small class="text-danger d-none" data-comun><i class="bi bi-exclamation-triangle me-1"></i>' +
                'Es una contraseña fácil de adivinar.</small>' +
            '<ul class="list-unstyled small mb-0 mt-1">' + lista + '</ul>';

        var barra = cont.querySelector('.progress-bar');
        var etiqueta = cont.querySelector('[data-nivel]');
        var aviso = cont.querySelector('[data-comun]');

        function pintar() {
            var v = input.value.trim();
            var r = evaluar(v);
            REQUISITOS.forEach(function (req) {
                var li = cont.querySelector('[data-req="' + req.clave + '"]');
                var ok = r.cumplidos[req.clave];
                li.className = ok ? 'text-success' : 'text-muted';
                li.querySelector('i').className = (ok ? 'bi bi-check-circle-fill' : 'bi bi-circle') + ' me-1';
            });
            if (v === '') {
                barra.style.width = '0%';
                etiqueta.innerHTML = '&nbsp;';
                aviso.classList.add('d-none');
                return;
            }
            var n = NIVELES[r.nivel];
            barra.style.width = n.ancho + '%';
            barra.className = 'progress-bar bg-' + n.color;
            etiqueta.textContent = n.texto;
            etiqueta.className = 'fw-semibold text-nowrap text-' + n.color;
            aviso.classList.toggle('d-none', !r.comun);
        }

        input.addEventListener('input', pintar);
        pintar();
    };
})();
