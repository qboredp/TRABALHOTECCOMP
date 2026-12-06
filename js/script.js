(function () {
    'use strict';

    var CHAVE_TEMA_STORAGE = 'sigaa_tema';
    var MENSAGEM_FILTRO_VAZIO = 'Nenhum registro encontrado para o filtro informado.';

    function normalizarTexto(texto) {
        if (!texto) {
            return '';
        }
        var str = String(texto).toLowerCase().trim();
        if (typeof str.normalize === 'function') {
            str = str.normalize('NFD').replace(/[\u0300-\u036f]/g, '');
        }
        return str;
    }

    function elementoEstaVisivel(elemento) {
        if (!elemento) {
            return false;
        }
        if (elemento.disabled) {
            return false;
        }
        if (elemento.type && elemento.type.toLowerCase() === 'hidden') {
            return false;
        }
        var atual = elemento;
        while (atual && atual !== document.body && atual !== document.documentElement) {
            if (atual.classList && (atual.classList.contains('oculto') || atual.classList.contains('hidden'))) {
                return false;
            }
            if (atual.hasAttribute && atual.hasAttribute('hidden')) {
                return false;
            }
            var estilo = window.getComputedStyle ? window.getComputedStyle(atual) : null;
            if (estilo && (estilo.display === 'none' || estilo.visibility === 'hidden')) {
                return false;
            }
            atual = atual.parentElement;
        }
        return true;
    }

    function converterNotaParaNumero(valor) {
        if (valor === null || valor === undefined) {
            return null;
        }
        var limpo = String(valor).trim().replace(',', '.');
        if (limpo === '') {
            return null;
        }
        var numero = Number(limpo);
        if (Number.isNaN(numero) || !Number.isFinite(numero)) {
            return NaN;
        }
        return numero;
    }

    function formatarMedia(media) {
        var arredondada = Math.round(media * 100) / 100;
        var casas = (Math.round(arredondada * 10) === arredondada * 10) ? 1 : 2;
        return arredondada.toFixed(casas).replace('.', ',');
    }

    function atualizarBotoesTema(modoEscuroAtivo) {
        var botoes = document.querySelectorAll('#btn-tema, .btn-tema, [data-acao="alternar-tema"]');
        botoes.forEach(function (botao) {
            botao.textContent = modoEscuroAtivo ? 'Modo Claro' : 'Modo Escuro';
            botao.setAttribute('aria-pressed', modoEscuroAtivo ? 'true' : 'false');
            botao.setAttribute(
                'title',
                modoEscuroAtivo ? 'Alternar para o Modo Claro' : 'Alternar para o Modo Escuro'
            );
        });
    }

    function inicializarModoEscuro() {
        var temaSalvo = null;
        try {
            temaSalvo = window.localStorage.getItem(CHAVE_TEMA_STORAGE);
        } catch (erro) {
            temaSalvo = null;
        }

        if (temaSalvo === 'escuro') {
            document.body.classList.add('dark-mode');
        } else if (temaSalvo === 'claro') {
            document.body.classList.remove('dark-mode');
        }

        atualizarBotoesTema(document.body.classList.contains('dark-mode'));

        var botoes = document.querySelectorAll('#btn-tema, .btn-tema, [data-acao="alternar-tema"]');
        botoes.forEach(function (botao) {
            botao.addEventListener('click', function (evento) {
                evento.preventDefault();
                var ativoAgora = document.body.classList.toggle('dark-mode');
                try {
                    window.localStorage.setItem(CHAVE_TEMA_STORAGE, ativoAgora ? 'escuro' : 'claro');
                } catch (erroStorage) {

                }
                atualizarBotoesTema(ativoAgora);
            });
        });
    }

    function limparErroCampo(alvo) {
        if (!alvo) {
            return;
        }
        alvo.classList.remove('campo-invalido');
        alvo.removeAttribute('aria-invalid');

        var container = alvo.closest('.grupo-campo, .campo-form, .grupo-radios, .opcoes-perfil, .seletor-tipo-admin') || alvo.parentElement;
        if (!container) {
            return;
        }

        var mensagens = container.querySelectorAll('.mensagem-validacao[data-gerado-js="true"]');
        mensagens.forEach(function (msg) {
            msg.remove();
        });

        var msgExistente = container.querySelector('.mensagem-validacao:not([data-fixo="true"])');
        if (msgExistente && msgExistente.dataset.geradoJs === 'true') {
            msgExistente.remove();
        }
    }

    function limparErrosValidacao(escopo) {
        var raiz = escopo || document;
        var invalidos = raiz.querySelectorAll('.campo-invalido');
        invalidos.forEach(function (el) {
            el.classList.remove('campo-invalido');
            el.removeAttribute('aria-invalid');
        });

        var mensagensJs = raiz.querySelectorAll('.mensagem-validacao[data-gerado-js="true"]');
        mensagensJs.forEach(function (msg) {
            msg.remove();
        });
    }

    function exibirErroCampo(alvo, mensagem) {
        if (!alvo) {
            return;
        }

        var ehGrupo = alvo.classList.contains('grupo-radios') ||
            alvo.classList.contains('opcoes-perfil') ||
            alvo.classList.contains('seletor-tipo-admin') ||
            alvo.classList.contains('caixa-selecao-multipla') ||
            alvo.classList.contains('lista-checkbox-branca') ||
            alvo.classList.contains('grid-checkboxes');

        if (!ehGrupo) {
            alvo.classList.add('campo-invalido');
            alvo.setAttribute('aria-invalid', 'true');
        } else {
            alvo.classList.add('campo-invalido');
        }

        var container = alvo.closest('.grupo-campo, .campo-form') || alvo.parentElement;
        if (!container) {
            return;
        }

        if (ehGrupo) {
            var irmao = alvo.nextElementSibling;
            if (irmao && irmao.classList.contains('mensagem-validacao') && irmao.dataset.geradoJs === 'true') {
                irmao.remove();
            }
        } else {
            var antigas = container.querySelectorAll('.mensagem-validacao[data-gerado-js="true"]');
            antigas.forEach(function (m) {
                m.remove();
            });
        }

        var spanErro = document.createElement('span');
        spanErro.className = 'mensagem-validacao';
        spanErro.dataset.geradoJs = 'true';
        spanErro.setAttribute('role', 'alert');
        spanErro.textContent = mensagem;

        if (ehGrupo) {
            alvo.insertAdjacentElement('afterend', spanErro);
        } else {
            alvo.insertAdjacentElement('afterend', spanErro);
        }
    }

    function inicializarAlternanciaAdmin() {
        var seletorRadios = [
            'input[name="tipo_cadastro"]',
            'input[name="perfil_admin"]',
            '.seletor-tipo-admin input[type="radio"]'
        ].join(', ');

        var radiosAdmin = document.querySelectorAll(seletorRadios);
        var paineisAdmin = document.querySelectorAll('[data-painel-tipo]');

        if (radiosAdmin.length === 0 || paineisAdmin.length === 0) {
            return;
        }

        function ativarPainelAdmin(tipoSelecionado, atualizarHistorico) {
            if (!tipoSelecionado) {
                return;
            }
            var tipoNormalizado = String(tipoSelecionado).toLowerCase().trim();

            paineisAdmin.forEach(function (painel) {
                var tipoPainel = String(painel.dataset.painelTipo || '').toLowerCase().trim();
                var corresponde = (tipoPainel === tipoNormalizado) ||
                    (tipoNormalizado === 'turma' && tipoPainel === 'turmas') ||
                    (tipoNormalizado === 'turmas' && tipoPainel === 'turma');

                if (corresponde) {
                    painel.classList.remove('oculto', 'hidden');
                    painel.removeAttribute('hidden');

                    painel.querySelectorAll('input, select, textarea, button').forEach(function (campo) {
                        if (campo.dataset.desabilitadoPeloPainel === 'true') {
                            campo.disabled = false;
                            delete campo.dataset.desabilitadoPeloPainel;
                        }
                    });
                } else {
                    painel.classList.add('oculto');

                    painel.querySelectorAll('input, select, textarea').forEach(function (campo) {
                        if (campo.name && !radiosAdminContem(campo) && !campo.disabled) {
                            campo.disabled = true;
                            campo.dataset.desabilitadoPeloPainel = 'true';
                        }
                    });
                }
            });

            radiosAdmin.forEach(function (radio) {
                if (String(radio.value).toLowerCase().trim() === tipoNormalizado) {
                    radio.checked = true;
                }
            });

            var inputsHiddenTipo = document.querySelectorAll('input[type="hidden"][name="tipo_cadastro"], input[type="hidden"][name="tipo"]');
            inputsHiddenTipo.forEach(function (inputHidden) {
                if (inputHidden.dataset.sincronizarTipo !== 'false') {
                    inputHidden.value = tipoNormalizado;
                }
            });

            var linksAbasAdmin = document.querySelectorAll('[data-tipo-admin]');
            linksAbasAdmin.forEach(function (link) {
                var linkTipo = String(link.dataset.tipoAdmin || '').toLowerCase().trim();
                link.classList.toggle('ativo', linkTipo === tipoNormalizado);
            });

            var containerAdmin = document.querySelector('#painel-admin') || document;
            limparErrosValidacao(containerAdmin);

            if (atualizarHistorico && window.history && typeof window.history.replaceState === 'function') {
                try {
                    var urlAtual = new URL(window.location.href);
                    urlAtual.searchParams.set('tipo', tipoNormalizado);
                    window.history.replaceState({ tipo: tipoNormalizado }, '', urlAtual.toString());
                } catch (erroUrl) {

                }
            }
        }

        function radiosAdminContem(elemento) {
            for (var i = 0; i < radiosAdmin.length; i++) {
                if (radiosAdmin[i] === elemento) {
                    return true;
                }
            }
            return false;
        }

        radiosAdmin.forEach(function (radio) {
            radio.addEventListener('change', function () {
                if (radio.checked) {
                    ativarPainelAdmin(radio.value, true);
                }
            });
        });

        var linksTipo = document.querySelectorAll('[data-tipo-admin]');
        linksTipo.forEach(function (link) {
            link.addEventListener('click', function (evento) {
                var alvoTipo = link.dataset.tipoAdmin;
                if (alvoTipo) {
                    evento.preventDefault();
                    ativarPainelAdmin(alvoTipo, true);
                }
            });
        });

        var radioMarcado = null;
        radiosAdmin.forEach(function (r) {
            if (r.checked) {
                radioMarcado = r;
            }
        });

        if (radioMarcado) {
            ativarPainelAdmin(radioMarcado.value, false);
        }
    }

    function localizarInputPresenca(celula) {
        if (!celula) {
            return null;
        }

        if (celula.dataset.inputAlvo) {
            var porSeletor = document.querySelector(celula.dataset.inputAlvo);
            if (porSeletor) {
                return porSeletor;
            }
            var porId = document.getElementById(celula.dataset.inputAlvo);
            if (porId) {
                return porId;
            }
        }

        var interno = celula.querySelector('input[type="hidden"]');
        if (interno) {
            return interno;
        }

        if (celula.nextElementSibling && celula.nextElementSibling.matches('input[type="hidden"]')) {
            return celula.nextElementSibling;
        }
        if (celula.previousElementSibling && celula.previousElementSibling.matches('input[type="hidden"]')) {
            return celula.previousElementSibling;
        }

        var alunoId = celula.dataset.alunoId;
        var aulaNum = celula.dataset.aula || celula.dataset.numeroAula;
        var escopoLinha = celula.closest('.linha-presenca-servidor, tr, .grade-presenca, .celulas-presenca, form');

        if (escopoLinha && aulaNum) {
            if (alunoId) {
                var seletorEspecifico = 'input[type="hidden"][data-aluno-id="' + alunoId + '"][data-aula="' + aulaNum + '"]';
                var encontradoData = escopoLinha.querySelector(seletorEspecifico);
                if (encontradoData) {
                    return encontradoData;
                }
                var porNomeArray = escopoLinha.querySelector(
                    'input[type="hidden"][name="presencas[' + alunoId + '][' + aulaNum + ']"], ' +
                    'input[type="hidden"][name="presenca[' + alunoId + '][' + aulaNum + ']"]'
                );
                if (porNomeArray) {
                    return porNomeArray;
                }
            } else {
                var naMesmaLinha = escopoLinha.querySelector('input[type="hidden"][data-aula="' + aulaNum + '"]');
                if (naMesmaLinha) {
                    return naMesmaLinha;
                }
            }
        }

        var pai = celula.parentElement;
        if (pai && !pai.classList.contains('grade-presenca') && !pai.classList.contains('celulas-presenca')) {
            var hiddenNoPai = pai.querySelector('input[type="hidden"]');
            if (hiddenNoPai) {
                return hiddenNoPai;
            }
        }

        return null;
    }

    function aplicarStatusCelulaPresenca(celula, novoStatus) {
        var statusLimpo = (String(novoStatus).toUpperCase().trim() === 'F') ? 'F' : 'P';
        var inputHidden = localizarInputPresenca(celula);

        if (inputHidden && celula.contains(inputHidden)) {
            var textoSpan = celula.querySelector('.texto-presenca');
            if (textoSpan) {
                textoSpan.textContent = statusLimpo;
            } else {

                Array.prototype.slice.call(celula.childNodes).forEach(function (no) {
                    if (no.nodeType === Node.TEXT_NODE) {
                        celula.removeChild(no);
                    }
                });
                celula.insertBefore(document.createTextNode(statusLimpo), inputHidden);
            }
        } else {
            celula.textContent = statusLimpo;
        }

        celula.dataset.status = statusLimpo;
        celula.dataset.valor = statusLimpo;
        celula.classList.toggle('presente', statusLimpo === 'P');
        celula.classList.toggle('falta', statusLimpo === 'F');
        celula.setAttribute(
            'aria-label',
            statusLimpo === 'P' ? 'Presente (clique para alterar para Falta)' : 'Falta (clique para alterar para Presente)'
        );

        if (inputHidden) {
            inputHidden.value = statusLimpo;
        }

        atualizarResumoPresencaLinha(celula.closest('.linha-presenca-servidor, tr'));
    }

    function atualizarResumoPresencaLinha(linha) {
        if (!linha) {
            return;
        }
        var resumoEl = linha.querySelector('.resumo-presenca-linha, [data-resumo-presenca]');
        if (!resumoEl) {
            return;
        }
        var celulas = linha.querySelectorAll('.celula-presenca, .btn-presenca');
        if (celulas.length === 0) {
            return;
        }

        var totalPresencas = 0;
        celulas.forEach(function (cel) {
            var st = obterStatusAtualCelula(cel);
            if (st === 'P') {
                totalPresencas++;
            }
        });

        resumoEl.textContent = totalPresencas + '/' + celulas.length + ' P';
    }

    function obterStatusAtualCelula(celula) {
        var bruto = celula.dataset.status || celula.dataset.valor || celula.textContent || 'P';
        return (String(bruto).toUpperCase().trim() === 'F') ? 'F' : 'P';
    }

    function inicializarGradePresencas() {
        var celulas = document.querySelectorAll('.celula-presenca, .btn-presenca');
        if (celulas.length === 0) {
            return;
        }

        celulas.forEach(function (celula) {

            if (celula.tagName === 'BUTTON' && (!celula.getAttribute('type') || celula.getAttribute('type').toLowerCase() === 'submit')) {
                celula.setAttribute('type', 'button');
            }
            if (celula.tagName !== 'BUTTON' && !celula.hasAttribute('tabindex')) {
                celula.setAttribute('tabindex', '0');
                celula.setAttribute('role', 'button');
            }

            var statusInicial = obterStatusAtualCelula(celula);
            aplicarStatusCelulaPresenca(celula, statusInicial);

            celula.addEventListener('click', function (evento) {
                evento.preventDefault();
                var atual = obterStatusAtualCelula(celula);
                var proximo = (atual === 'P') ? 'F' : 'P';
                aplicarStatusCelulaPresenca(celula, proximo);
            });

            celula.addEventListener('keydown', function (evento) {
                if (celula.tagName !== 'BUTTON' && (evento.key === ' ' || evento.key === 'Enter')) {
                    evento.preventDefault();
                    var atual = obterStatusAtualCelula(celula);
                    var proximo = (atual === 'P') ? 'F' : 'P';
                    aplicarStatusCelulaPresenca(celula, proximo);
                }
            });
        });

        var botoesLote = document.querySelectorAll('[data-marcar-todos]');
        botoesLote.forEach(function (botao) {
            if (botao.tagName === 'BUTTON' && !botao.getAttribute('type')) {
                botao.setAttribute('type', 'button');
            }
            botao.addEventListener('click', function (evento) {
                evento.preventDefault();
                var valorAlvo = String(botao.dataset.marcarTodos || 'P').toUpperCase().trim() === 'F' ? 'F' : 'P';
                var escopo = botao.closest('form, .painel-central, .container-presencas') || document;
                var celulasEscopo = escopo.querySelectorAll('.celula-presenca, .btn-presenca');
                celulasEscopo.forEach(function (cel) {
                    aplicarStatusCelulaPresenca(cel, valorAlvo);
                });
            });
        });
    }

    function recalcularLinhaNotas(linha) {
        if (!linha || linha.classList.contains('cabecalho-notas')) {
            return true;
        }

        var inputsNota = linha.querySelectorAll('.input-nota, input[data-nota]');
        if (inputsNota.length === 0) {
            inputsNota = linha.querySelectorAll('input[type="number"], input[type="text"]');
        }

        if (inputsNota.length === 0) {
            return true;
        }

        var mediaElemento = linha.querySelector('.media-calculada, .valor-media, [data-media-aluno]');
        var valoresNumericos = [];
        var linhaValida = true;

        inputsNota.forEach(function (input) {
            var numero = converterNotaParaNumero(input.value);
            if (numero === null) {
                input.classList.remove('campo-invalido');
                input.removeAttribute('aria-invalid');
                input.removeAttribute('title');
            } else if (Number.isNaN(numero) || numero < 0 || numero > 10) {
                input.classList.add('campo-invalido');
                input.setAttribute('aria-invalid', 'true');
                input.setAttribute('title', 'Informe uma nota entre 0 e 10.');
                linhaValida = false;
            } else {
                input.classList.remove('campo-invalido');
                input.removeAttribute('aria-invalid');
                input.removeAttribute('title');
                valoresNumericos.push(numero);
            }
        });

        if (!mediaElemento) {
            return linhaValida;
        }

        mediaElemento.classList.remove('media-aprovado', 'media-reprovado');

        if (!linhaValida) {
            mediaElemento.textContent = 'Invalida';
            mediaElemento.classList.add('media-reprovado');
            return false;
        }

        if (valoresNumericos.length === 0) {
            mediaElemento.textContent = '-';
            return true;
        }

        var n1 = converterNotaParaNumero(inputsNota[0] ? inputsNota[0].value : '');
        var n2 = inputsNota.length > 1 ? converterNotaParaNumero(inputsNota[1].value) : null;
        var mediaCalculada = 0;

        if (n1 !== null && n2 !== null) {
            mediaCalculada = (n1 + n2) / 2;
        } else if (n1 !== null && n2 === null) {
            mediaCalculada = inputsNota.length > 1 ? (n1 / 2) : n1;
        } else if (n1 === null && n2 !== null) {
            mediaCalculada = n2 / 2;
        }

        var textoFormatado = formatarMedia(mediaCalculada);
        if (mediaElemento.tagName === 'INPUT') {
            mediaElemento.value = textoFormatado;
        } else {
            mediaElemento.textContent = textoFormatado;
        }

        if (mediaCalculada >= 6.0) {
            mediaElemento.classList.add('media-aprovado');
        } else {
            mediaElemento.classList.add('media-reprovado');
        }

        return true;
    }

    function inicializarCalculoMedias() {
        var linhasNotas = document.querySelectorAll('.linha-atribuir-nota:not(.cabecalho-notas), tr[data-linha-notas]');
        if (linhasNotas.length === 0) {
            return;
        }

        linhasNotas.forEach(function (linha) {
            var inputs = linha.querySelectorAll('.input-nota, input[type="number"], input[type="text"]');
            inputs.forEach(function (input) {
                if (input.readOnly || input.classList.contains('media-calculada')) {
                    return;
                }
                input.addEventListener('input', function () {
                    recalcularLinhaNotas(linha);
                });
                input.addEventListener('change', function () {
                    recalcularLinhaNotas(linha);
                });
            });

            recalcularLinhaNotas(linha);
        });
    }

    function validarFormularioLogin(form) {
        limparErrosValidacao(form);
        var primeiroErro = null;

        var radiosPerfil = form.querySelectorAll('input[type="radio"][name="perfil"], input[type="radio"][name="tipo_usuario"], input[type="radio"]');
        if (radiosPerfil.length > 0) {
            var algumMarcado = false;
            var valorPerfil = '';
            radiosPerfil.forEach(function (r) {
                if (r.checked) {
                    algumMarcado = true;
                    valorPerfil = String(r.value).toLowerCase().trim();
                }
            });

            if (!algumMarcado || (valorPerfil !== 'aluno' && valorPerfil !== 'servidor')) {
                var grupoPerfil = radiosPerfil[0].closest('.grupo-radios, .opcoes-perfil') || radiosPerfil[0].parentElement;
                exibirErroCampo(grupoPerfil, 'Selecione um perfil de acesso (Aluno ou Servidor).');
                primeiroErro = radiosPerfil[0];
            }
        }

        var campoNome = form.querySelector('input[name="nome"], input[name="usuario"], input[name="login"], input[type="text"]');
        if (campoNome) {
            var valorNome = String(campoNome.value || '').trim();
            if (valorNome.length < 2) {
                exibirErroCampo(campoNome, 'Informe seu nome ou identificacao (minimo de 2 caracteres).');
                if (!primeiroErro) {
                    primeiroErro = campoNome;
                }
            }
        }

        var campoSenha = form.querySelector('input[name="senha"], input[type="password"]');
        if (campoSenha) {
            var valorSenha = String(campoSenha.value || '');
            if (valorSenha.trim() === '') {
                exibirErroCampo(campoSenha, 'Informe sua senha para entrar no sistema.');
                if (!primeiroErro) {
                    primeiroErro = campoSenha;
                }
            }
        }

        return primeiroErro;
    }

    function obterNomeAmigavelCampo(campo) {
        if (campo.dataset && campo.dataset.rotulo) {
            return campo.dataset.rotulo;
        }
        if (campo.id) {
            var labelAssociado = document.querySelector('label[for="' + campo.id + '"]');
            if (labelAssociado && labelAssociado.textContent.trim() !== '') {
                return labelAssociado.textContent.replace('*', '').replace(':', '').trim();
            }
        }
        var grupo = campo.closest('.grupo-campo, .campo-form');
        if (grupo) {
            var labelInterno = grupo.querySelector('.label-campo, label');
            if (labelInterno && labelInterno.textContent.trim() !== '') {
                return labelInterno.textContent.replace('*', '').replace(':', '').trim();
            }
        }
        if (campo.getAttribute('placeholder')) {
            return campo.getAttribute('placeholder').trim();
        }
        return campo.getAttribute('name') || 'Este campo';
    }

    function validarFormularioAdministrativo(form) {
        limparErrosValidacao(form);
        var primeiroErro = null;

        var campos = form.querySelectorAll('input, select, textarea');
        campos.forEach(function (campo) {
            if (!elementoEstaVisivel(campo)) {
                return;
            }

            var tipo = (campo.type || '').toLowerCase();
            if (tipo === 'submit' || tipo === 'button' || tipo === 'reset' || tipo === 'radio' || tipo === 'checkbox') {
                return;
            }

            var nomeAttr = String(campo.name || '').toLowerCase();
            var valor = String(campo.value || '').trim();
            var obrigatorio = campo.hasAttribute('required') ||
                campo.dataset.obrigatorio === 'true' ||
                nomeAttr === 'nome' ||
                nomeAttr === 'nome_aluno' ||
                nomeAttr === 'nome_servidor' ||
                nomeAttr === 'nome_materia' ||
                nomeAttr === 'materia_nome' ||
                nomeAttr === 'numero' ||
                nomeAttr === 'numero_turma' ||
                nomeAttr === 'turma_numero' ||
                nomeAttr === 'turma_id';

            var rotulo = obterNomeAmigavelCampo(campo);

            if (obrigatorio && valor === '') {
                var msgVazio = (campo.tagName === 'SELECT')
                    ? 'Selecione uma opcao valida para "' + rotulo + '".'
                    : 'Preencha o campo obrigatorio "' + rotulo + '".';
                exibirErroCampo(campo, msgVazio);
                if (!primeiroErro) {
                    primeiroErro = campo;
                }
                return;
            }

            if (valor !== '' && (nomeAttr.indexOf('nome') !== -1) && valor.length < 2) {
                exibirErroCampo(campo, 'O campo "' + rotulo + '" deve ter pelo menos 2 caracteres.');
                if (!primeiroErro) {
                    primeiroErro = campo;
                }
                return;
            }

            if (valor !== '' && (tipo === 'email' || nomeAttr.indexOf('email') !== -1)) {
                var regexEmail = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
                if (!regexEmail.test(valor)) {
                    exibirErroCampo(campo, 'Informe um endereco de e-mail valido.');
                    if (!primeiroErro) {
                        primeiroErro = campo;
                    }
                }
            }
        });

        var gruposCheckboxes = form.querySelectorAll('[data-min-selecionados]');
        gruposCheckboxes.forEach(function (grupo) {
            if (!elementoEstaVisivel(grupo)) {
                return;
            }
            var minimo = parseInt(grupo.dataset.minSelecionados || '1', 10);
            if (Number.isNaN(minimo) || minimo <= 0) {
                return;
            }
            var marcados = grupo.querySelectorAll('input[type="checkbox"]:checked').length;
            if (marcados < minimo) {
                var msgGrupo = grupo.dataset.mensagemErro || ('Selecione pelo menos ' + minimo + ' opcao(oes) na lista.');
                exibirErroCampo(grupo, msgGrupo);
                if (!primeiroErro) {
                    primeiroErro = grupo.querySelector('input[type="checkbox"]') || grupo;
                }
            }
        });

        return primeiroErro;
    }

    function validarFormularioNotas(form) {
        limparErrosValidacao(form);
        var primeiroInvalido = null;

        var linhas = form.querySelectorAll('.linha-atribuir-nota:not(.cabecalho-notas), tr[data-linha-notas]');
        linhas.forEach(function (linha) {
            recalcularLinhaNotas(linha);
        });

        var inputsNota = form.querySelectorAll('.input-nota, input[data-nota], .linha-atribuir-nota input[type="number"], .linha-atribuir-nota input[type="text"]');
        inputsNota.forEach(function (input) {
            if (input.readOnly || input.classList.contains('media-calculada') || !elementoEstaVisivel(input)) {
                return;
            }
            var numero = converterNotaParaNumero(input.value);
            if (numero !== null && (Number.isNaN(numero) || numero < 0 || numero > 10)) {
                input.classList.add('campo-invalido');
                input.setAttribute('aria-invalid', 'true');
                if (!primeiroInvalido) {
                    primeiroInvalido = input;
                }
            }
        });

        var alertaExistente = form.querySelector('.alerta-erro-notas-js');
        if (alertaExistente) {
            alertaExistente.remove();
        }

        if (primeiroInvalido) {
            var aviso = document.createElement('div');
            aviso.className = 'alerta alerta-erro alerta-erro-notas-js';
            aviso.setAttribute('role', 'alert');

            var textoAviso = document.createElement('span');
            textoAviso.textContent = 'Corrija os campos destacados: todas as notas devem estar no intervalo de 0 a 10.';
            aviso.appendChild(textoAviso);

            form.insertBefore(aviso, form.firstChild);
        }

        return primeiroInvalido;
    }

    function inicializarValidacaoFormularios() {

        document.addEventListener('input', function (evento) {
            var alvo = evento.target;
            if (alvo && alvo.classList && alvo.classList.contains('campo-invalido') && !alvo.classList.contains('input-nota')) {
                limparErroCampo(alvo);
            }
        });

        document.addEventListener('change', function (evento) {
            var alvo = evento.target;
            if (!alvo) {
                return;
            }
            if (alvo.classList && alvo.classList.contains('campo-invalido') && !alvo.classList.contains('input-nota')) {
                limparErroCampo(alvo);
            }
            if (alvo.type === 'radio' || alvo.type === 'checkbox') {
                var grupo = alvo.closest('.grupo-radios, .opcoes-perfil, .seletor-tipo-admin, .caixa-selecao-multipla, .lista-checkbox-branca, .grid-checkboxes');
                if (grupo && grupo.classList.contains('campo-invalido')) {
                    grupo.classList.remove('campo-invalido');
                    var prox = grupo.nextElementSibling;
                    if (prox && prox.classList.contains('mensagem-validacao') && prox.dataset.geradoJs === 'true') {
                        prox.remove();
                    }
                }
            }
        });

        var formLogin = document.getElementById('form-login');
        if (formLogin) {
            formLogin.setAttribute('novalidate', 'novalidate');
            formLogin.addEventListener('submit', function (evento) {
                var campoComErro = validarFormularioLogin(formLogin);
                if (campoComErro) {
                    evento.preventDefault();
                    if (typeof campoComErro.focus === 'function') {
                        campoComErro.focus();
                    }
                }
            });
        }

        var seletoresAdminForms = [
            '#form-admin-principal',
            '#form-admin-materia',
            '#form-editar',
            'form[data-validar="sigaa"]'
        ].join(', ');

        var formsValidaveis = document.querySelectorAll(seletoresAdminForms);
        formsValidaveis.forEach(function (form) {
            if (form.id === 'form-login' || form.id === 'form-atribuir-notas') {
                return;
            }
            form.setAttribute('novalidate', 'novalidate');
            form.addEventListener('submit', function (evento) {
                var campoComErro = validarFormularioAdministrativo(form);
                if (campoComErro) {
                    evento.preventDefault();
                    if (typeof campoComErro.focus === 'function') {
                        campoComErro.focus();
                    }
                }
            });
        });

        var formsNotas = document.querySelectorAll('#form-atribuir-notas, form[data-form-notas]');
        if (formsNotas.length === 0) {
            var linhaExemplo = document.querySelector('.linha-atribuir-nota');
            if (linhaExemplo && linhaExemplo.closest('form')) {
                formsNotas = [linhaExemplo.closest('form')];
            }
        }

        formsNotas.forEach(function (formNota) {
            formNota.setAttribute('novalidate', 'novalidate');
            formNota.addEventListener('submit', function (evento) {
                var notaInvalida = validarFormularioNotas(formNota);
                if (notaInvalida) {
                    evento.preventDefault();
                    if (typeof notaInvalida.focus === 'function') {
                        notaInvalida.focus();
                    }
                }
            });
        });
    }

    function filtrarTabelaDom(tabela, termo, categoria) {
        if (!tabela) {
            return;
        }
        var tbody = tabela.querySelector('tbody');
        if (!tbody) {
            return;
        }

        var linhas = tbody.querySelectorAll('tr:not([data-linha-vazia="true"])');
        if (linhas.length === 0) {
            return;
        }

        var visiveis = 0;
        var termoNorm = normalizarTexto(termo);
        var catNorm = normalizarTexto(categoria);

        linhas.forEach(function (linha) {

            if (linha.dataset.semRegistrosOriginais === 'true') {
                return;
            }

            var textoLinha = normalizarTexto(linha.textContent);
            var attrCategoria = normalizarTexto(
                (linha.dataset.categoria || '') + ' ' +
                (linha.dataset.turma || '') + ' ' +
                (linha.dataset.tipo || '') + ' ' +
                linha.textContent
            );

            var passaTermo = (termoNorm === '') || (textoLinha.indexOf(termoNorm) !== -1);
            var passaCategoria = (catNorm === '' || catNorm === 'todos' || catNorm === 'todas') ||
                (attrCategoria.indexOf(catNorm) !== -1);

            if (passaTermo && passaCategoria) {
                linha.classList.remove('oculto');
                visiveis++;
            } else {
                linha.classList.add('oculto');
            }
        });

        var linhaAviso = tbody.querySelector('tr[data-linha-vazia="true"]');

        if (visiveis === 0) {
            if (!linhaAviso) {
                var totalColunas = tabela.querySelectorAll('thead th').length || 1;
                linhaAviso = document.createElement('tr');
                linhaAviso.dataset.linhaVazia = 'true';

                var celulaAviso = document.createElement('td');
                celulaAviso.setAttribute('colspan', String(totalColunas));
                celulaAviso.className = 'texto-centro';
                celulaAviso.textContent = MENSAGEM_FILTRO_VAZIO;

                linhaAviso.appendChild(celulaAviso);
                tbody.appendChild(linhaAviso);
            } else {
                linhaAviso.classList.remove('oculto');
            }
        } else if (linhaAviso) {
            linhaAviso.classList.add('oculto');
        }
    }

    function filtrarListaDom(containerLista, termo) {
        if (!containerLista) {
            return;
        }

        var itens = containerLista.querySelectorAll('li:not([data-item-vazio="true"]), .item-filtravel');
        if (itens.length === 0) {
            return;
        }

        var termoNorm = normalizarTexto(termo);
        var visiveis = 0;

        itens.forEach(function (item) {
            var textoItem = normalizarTexto(item.textContent);
            if (termoNorm === '' || textoItem.indexOf(termoNorm) !== -1) {
                item.classList.remove('oculto');
                visiveis++;
            } else {
                item.classList.add('oculto');
            }
        });

        var avisoLista = containerLista.querySelector('[data-item-vazio="true"]');
        if (visiveis === 0) {
            if (!avisoLista) {
                var ehUlOl = (containerLista.tagName === 'UL' || containerLista.tagName === 'OL');
                avisoLista = document.createElement(ehUlOl ? 'li' : 'p');
                avisoLista.dataset.itemVazio = 'true';
                avisoLista.className = 'texto-centro mt-16';
                avisoLista.textContent = MENSAGEM_FILTRO_VAZIO;
                containerLista.appendChild(avisoLista);
            } else {
                avisoLista.classList.remove('oculto');
            }
        } else if (avisoLista) {
            avisoLista.classList.add('oculto');
        }
    }

    function inicializarFiltrosInstantaneos() {

        var camposBuscaTabela = document.querySelectorAll('[data-filtro-tabela], #campo-busca-rapida');
        var seletorCategoriaGlobal = document.querySelector('[data-filtro-categoria], #filtro-categoria-rapida');

        camposBuscaTabela.forEach(function (campo) {
            var executarFiltroTabela = function () {
                var seletorAlvo = campo.dataset.filtroTabela;
                var tabelasAlvo = [];

                if (seletorAlvo && seletorAlvo !== 'true' && seletorAlvo !== '') {
                    tabelasAlvo = document.querySelectorAll(seletorAlvo);
                    if (tabelasAlvo.length === 0) {
                        var porId = document.getElementById(seletorAlvo);
                        if (porId) {
                            tabelasAlvo = [porId];
                        }
                    }
                } else {
                    var secaoProxima = campo.closest('.secao-gerenciamento, .bloco-conteudo');
                    if (secaoProxima) {
                        tabelasAlvo = secaoProxima.querySelectorAll('table.tabela-sigaa, table.tabela-crud, table');
                    }
                    if (tabelasAlvo.length === 0) {
                        tabelasAlvo = document.querySelectorAll('table.tabela-sigaa, table.tabela-crud');
                    }
                }

                var valorCategoria = seletorCategoriaGlobal ? seletorCategoriaGlobal.value : '';
                tabelasAlvo.forEach(function (tabela) {
                    filtrarTabelaDom(tabela, campo.value, valorCategoria);
                });

                var contadorEl = document.querySelector('[data-contador-filtro]');
                if (contadorEl && tabelasAlvo.length > 0) {
                    var totalVisiveis = 0;
                    tabelasAlvo.forEach(function (tab) {
                        totalVisiveis += tab.querySelectorAll('tbody tr:not(.oculto):not([data-linha-vazia="true"])').length;
                    });
                    contadorEl.textContent = totalVisiveis + ' registro(s) exibido(s)';
                }
            };

            campo.addEventListener('input', executarFiltroTabela);
            campo.addEventListener('keyup', executarFiltroTabela);
            campo.addEventListener('change', executarFiltroTabela);

            if (seletorCategoriaGlobal) {
                seletorCategoriaGlobal.addEventListener('change', executarFiltroTabela);
            }
        });

        var camposFiltroLista = document.querySelectorAll('#filtro-alunos-turma, [data-filtro-lista]');
        camposFiltroLista.forEach(function (campoLista) {
            var executarFiltroLista = function () {
                var seletorLista = campoLista.dataset.filtroLista;
                var listaAlvo = null;

                if (seletorLista) {
                    listaAlvo = document.querySelector(seletorLista) || document.getElementById(seletorLista);
                }
                if (!listaAlvo) {
                    var painel = campoLista.closest('.painel-central, section, main') || document;
                    listaAlvo = painel.querySelector('.lista-alunos-turma, .lista-simples-portal, ul');
                }

                if (listaAlvo) {
                    filtrarListaDom(listaAlvo, campoLista.value);
                }
            };

            campoLista.addEventListener('input', executarFiltroLista);
            campoLista.addEventListener('keyup', executarFiltroLista);
            campoLista.addEventListener('change', executarFiltroLista);
        });
    }

    function obterModalConfirmacao() {
        var overlay = document.getElementById('modal-confirmacao-exclusao') ||
            document.querySelector('.modal-overlay[data-modal-exclusao]');

        if (!overlay) {
            overlay = document.createElement('div');
            overlay.id = 'modal-confirmacao-exclusao';
            overlay.className = 'modal-overlay';
            overlay.dataset.modalExclusao = 'true';
            overlay.setAttribute('role', 'dialog');
            overlay.setAttribute('aria-modal', 'true');
            overlay.setAttribute('aria-labelledby', 'titulo-modal-exclusao');

            var caixa = document.createElement('div');
            caixa.className = 'modal-caixa';

            var titulo = document.createElement('h3');
            titulo.id = 'titulo-modal-exclusao';
            titulo.textContent = 'Confirmar Exclusao';

            var mensagem = document.createElement('p');
            mensagem.className = 'mt-16 mb-16';
            mensagem.dataset.modalMensagem = 'true';

            var acoes = document.createElement('div');
            acoes.className = 'acoes-centro mt-24';

            var btnCancelar = document.createElement('button');
            btnCancelar.type = 'button';
            btnCancelar.className = 'btn-secundario';
            btnCancelar.dataset.modalCancelar = 'true';
            btnCancelar.textContent = 'Cancelar';

            var btnConfirmar = document.createElement('button');
            btnConfirmar.type = 'button';
            btnConfirmar.className = 'btn-excluir btn-compacto';
            btnConfirmar.dataset.modalConfirmar = 'true';
            btnConfirmar.textContent = 'Confirmar Exclusao';

            acoes.appendChild(btnCancelar);
            acoes.appendChild(btnConfirmar);

            caixa.appendChild(titulo);
            caixa.appendChild(mensagem);
            caixa.appendChild(acoes);
            overlay.appendChild(caixa);
            document.body.appendChild(overlay);
        }

        return overlay;
    }

    function inicializarConfirmacaoExclusao() {
        var acaoConfirmadaPendente = null;

        document.addEventListener('click', function (evento) {
            var gatilho = evento.target.closest('.btn-excluir, [data-confirmar-exclusao]');
            if (!gatilho) {
                return;
            }

            if (gatilho.dataset.modalConfirmar === 'true' || gatilho.dataset.exclusaoLiberada === 'true') {
                return;
            }

            var nomeItem = gatilho.dataset.nomeItem ||
                gatilho.dataset.confirmarExclusao ||
                gatilho.getAttribute('data-nome') ||
                '';

            var textoConfirmacao = gatilho.dataset.mensagemConfirmacao || '';
            if (!textoConfirmacao) {
                if (nomeItem && nomeItem !== 'true') {
                    textoConfirmacao = 'Tem certeza de que deseja excluir "' + nomeItem + '"? Esta acao nao podera ser desfeita.';
                } else {
                    textoConfirmacao = 'Tem certeza de que deseja excluir este registro? Esta acao nao podera ser desfeita.';
                }
            }

            if (gatilho.dataset.confirmNativo === 'true') {
                if (!window.confirm(textoConfirmacao)) {
                    evento.preventDefault();
                }
                return;
            }

            evento.preventDefault();
            var modal = obterModalConfirmacao();
            var msgEl = modal.querySelector('[data-modal-mensagem]') || modal.querySelector('p');
            if (msgEl) {
                msgEl.textContent = textoConfirmacao;
            }

            acaoConfirmadaPendente = function () {
                if (gatilho.tagName === 'A' && gatilho.getAttribute('href')) {
                    window.location.href = gatilho.getAttribute('href');
                    return;
                }
                var formPai = gatilho.closest('form');
                if (formPai) {
                    gatilho.dataset.exclusaoLiberada = 'true';
                    if (typeof formPai.requestSubmit === 'function' && (gatilho.type === 'submit' || gatilho.tagName === 'BUTTON')) {
                        formPai.requestSubmit(gatilho);
                    } else {
                        formPai.submit();
                    }
                }
            };

            modal.classList.add('aberto', 'ativo');
            var btnCancelar = modal.querySelector('[data-modal-cancelar]');
            if (btnCancelar) {
                btnCancelar.focus();
            }
        });

        document.addEventListener('click', function (evento) {
            var modal = document.getElementById('modal-confirmacao-exclusao') ||
                document.querySelector('.modal-overlay.aberto, .modal-overlay.ativo');
            if (!modal) {
                return;
            }

            if (evento.target === modal || evento.target.closest('[data-modal-cancelar], [data-fechar-modal]')) {
                evento.preventDefault();
                modal.classList.remove('aberto', 'ativo');
                acaoConfirmadaPendente = null;
                return;
            }

            if (evento.target.closest('[data-modal-confirmar]')) {
                evento.preventDefault();
                modal.classList.remove('aberto', 'ativo');
                if (typeof acaoConfirmadaPendente === 'function') {
                    var executar = acaoConfirmadaPendente;
                    acaoConfirmadaPendente = null;
                    executar();
                }
            }
        });

        document.addEventListener('keydown', function (evento) {
            if (evento.key === 'Escape') {
                var modaisAbertos = document.querySelectorAll('.modal-overlay.aberto, .modal-overlay.ativo');
                modaisAbertos.forEach(function (m) {
                    m.classList.remove('aberto', 'ativo');
                });
                acaoConfirmadaPendente = null;
            }
        });
    }

    function inicializarAlertas() {

        var alertas = document.querySelectorAll('.alerta, .mensagem-sistema');
        alertas.forEach(function (alerta) {
            var btnFechar = alerta.querySelector('.btn-fechar-alerta');
            if (!btnFechar && alerta.dataset.semBotaoFechar !== 'true') {
                btnFechar = document.createElement('button');
                btnFechar.type = 'button';
                btnFechar.className = 'btn-fechar-alerta';
                btnFechar.setAttribute('aria-label', 'Fechar mensagem');
                btnFechar.setAttribute('title', 'Fechar mensagem');
                btnFechar.textContent = 'X';
                alerta.appendChild(btnFechar);
            }

            var tempoAuto = parseInt(alerta.dataset.autoFechar || '0', 10);
            if (tempoAuto > 0 || (alerta.classList.contains('alerta-sucesso') && alerta.dataset.autoFechar !== 'false')) {
                var atraso = tempoAuto > 0 ? tempoAuto : 6000;
                window.setTimeout(function () {
                    fecharElementoAlerta(alerta);
                }, atraso);
            }
        });

        document.addEventListener('click', function (evento) {
            var btn = evento.target.closest('.btn-fechar-alerta');
            if (!btn) {
                return;
            }
            evento.preventDefault();
            var alertaPai = btn.closest('.alerta, .mensagem-sistema');
            if (alertaPai) {
                fecharElementoAlerta(alertaPai);
            }
        });
    }

    function fecharElementoAlerta(alerta) {
        if (!alerta || alerta.dataset.fechando === 'true') {
            return;
        }
        alerta.dataset.fechando = 'true';
        alerta.style.transition = 'opacity 0.25s ease, transform 0.25s ease';
        alerta.style.opacity = '0';
        alerta.style.transform = 'translateY(-4px)';
        window.setTimeout(function () {
            if (alerta.parentElement) {
                alerta.remove();
            }
        }, 260);
    }

    function inicializarAbasPortal() {
        var secoesAbas = document.querySelectorAll('[data-secao-aba]');
        var gatilhosAbas = document.querySelectorAll('[data-aba-alvo]');

        if (secoesAbas.length < 2 || gatilhosAbas.length === 0) {
            return;
        }

        function ativarAbaPortal(nomeAba, atualizarUrl, linkClicado) {
            var abaNorm = String(nomeAba || '').toLowerCase().trim();
            var encontrouSecao = false;

            secoesAbas.forEach(function (secao) {
                if (String(secao.dataset.secaoAba || '').toLowerCase().trim() === abaNorm) {
                    encontrouSecao = true;
                }
            });

            if (!encontrouSecao) {
                return false;
            }

            secoesAbas.forEach(function (secao) {
                var ativa = String(secao.dataset.secaoAba || '').toLowerCase().trim() === abaNorm;
                secao.classList.toggle('oculto', !ativa);
                if (ativa) {
                    secao.removeAttribute('hidden');
                }
            });

            gatilhosAbas.forEach(function (gatilho) {
                var corresponde = String(gatilho.dataset.abaAlvo || '').toLowerCase().trim() === abaNorm;
                gatilho.classList.toggle('ativo', corresponde);
                if (corresponde) {
                    gatilho.setAttribute('aria-current', 'page');
                } else {
                    gatilho.removeAttribute('aria-current');
                }
            });

            if (linkClicado && linkClicado.dataset.tituloAba) {
                var tituloCentral = document.querySelector('.titulo-painel-central, #titulo-aba-atual');
                if (tituloCentral) {
                    tituloCentral.textContent = linkClicado.dataset.tituloAba;
                }
            }

            if (atualizarUrl && window.history && typeof window.history.replaceState === 'function') {
                try {
                    var url = new URL(window.location.href);
                    url.searchParams.set('aba', abaNorm);
                    window.history.replaceState({ aba: abaNorm }, '', url.toString());
                } catch (erroUrl) {

                }
            }

            return true;
        }

        gatilhosAbas.forEach(function (gatilho) {
            gatilho.addEventListener('click', function (evento) {
                var alvo = gatilho.dataset.abaAlvo;
                if (alvo && ativarAbaPortal(alvo, true, gatilho)) {
                    evento.preventDefault();
                }
            });
        });
    }

    function inicializarPersistenciaFormulariosAdmin() {
        var idsForms = [
            'form-admin-aluno',
            'form-admin-servidor',
            'form-admin-turma',
            'form-admin-materia'
        ];
        var prefixoStorage = 'sigaa_rascunho_';
        var chaveUltimoEnviado = 'sigaa_ultimo_form_enviado';

        try {
            var ultimoEnviado = window.sessionStorage.getItem(chaveUltimoEnviado);
            if (ultimoEnviado) {
                if (document.querySelector('.alerta-sucesso')) {
                    window.sessionStorage.removeItem(prefixoStorage + ultimoEnviado);
                }
                window.sessionStorage.removeItem(chaveUltimoEnviado);
            }
        } catch (erroStorageInit) {
            return;
        }

        function salvarRascunhoFormulario(form) {
            var dados = {};
            var elementos = form.querySelectorAll('input, select, textarea');

            elementos.forEach(function (el) {
                if (!el.name) {
                    return;
                }
                var tipo = (el.type || '').toLowerCase();
                if (tipo === 'hidden' || tipo === 'submit' || tipo === 'button' || tipo === 'reset') {
                    return;
                }
                if (tipo === 'checkbox') {
                    if (!Array.isArray(dados[el.name])) {
                        dados[el.name] = [];
                    }
                    if (el.checked) {
                        dados[el.name].push(el.value);
                    }
                } else if (tipo === 'radio') {
                    if (el.checked) {
                        dados[el.name] = el.value;
                    }
                } else {
                    dados[el.name] = el.value;
                }
            });

            try {
                window.sessionStorage.setItem(prefixoStorage + form.id, JSON.stringify(dados));
            } catch (erroStorageSet) {
            }
        }

        function restaurarRascunhoFormulario(form) {
            var bruto = null;
            try {
                bruto = window.sessionStorage.getItem(prefixoStorage + form.id);
            } catch (erroStorageGet) {
                return;
            }
            if (!bruto) {
                return;
            }

            var dados = null;
            try {
                dados = JSON.parse(bruto);
            } catch (erroJson) {
                return;
            }
            if (!dados || typeof dados !== 'object') {
                return;
            }

            var elementos = form.querySelectorAll('input, select, textarea');
            elementos.forEach(function (el) {
                if (!el.name || !Object.prototype.hasOwnProperty.call(dados, el.name)) {
                    return;
                }
                var tipo = (el.type || '').toLowerCase();
                if (tipo === 'hidden' || tipo === 'submit' || tipo === 'button' || tipo === 'reset') {
                    return;
                }
                if (tipo === 'checkbox') {
                    var listaMarcados = Array.isArray(dados[el.name]) ? dados[el.name] : [];
                    el.checked = listaMarcados.indexOf(el.value) !== -1;
                } else if (tipo === 'radio') {
                    el.checked = (el.value === dados[el.name]);
                } else if (el.tagName && el.tagName.toLowerCase() === 'select') {
                    var valorSalvo = String(dados[el.name]);
                    var existeOpcao = Array.prototype.some.call(el.options, function (opt) {
                        return opt.value === valorSalvo;
                    });
                    if (existeOpcao) {
                        el.value = valorSalvo;
                    }
                } else {
                    el.value = dados[el.name];
                }
            });
        }

        idsForms.forEach(function (idForm) {
            var form = document.getElementById(idForm);
            if (!form) {
                return;
            }

            restaurarRascunhoFormulario(form);

            form.addEventListener('input', function () {
                salvarRascunhoFormulario(form);
            });
            form.addEventListener('change', function () {
                salvarRascunhoFormulario(form);
            });
            form.addEventListener('submit', function () {
                salvarRascunhoFormulario(form);
                try {
                    window.sessionStorage.setItem(chaveUltimoEnviado, form.id);
                } catch (erroStorageSub) {
                }
            });
        });
    }

    document.addEventListener('DOMContentLoaded', function () {
        inicializarModoEscuro();
        inicializarAlternanciaAdmin();
        inicializarGradePresencas();
        inicializarCalculoMedias();
        inicializarValidacaoFormularios();
        inicializarFiltrosInstantaneos();
        inicializarConfirmacaoExclusao();
        inicializarAlertas();
        inicializarAbasPortal();
        inicializarPersistenciaFormulariosAdmin();
    });
})();
