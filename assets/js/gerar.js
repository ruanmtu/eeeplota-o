/* Gerar lotação · lê as matrizes (um PDF com vários cursos), mostra tudo numa página e salva as lotações neste navegador. */
import * as pdfjs from '../vendor/pdfjs/pdf.js';
import { lerPaginasDoPdf, interpretarDocumento } from './lotacao_pdf.js?v=5';
import { $, el, lerProfs, lerLots, gravarLots, tabelaVazia, linhasDoProfessor, cartaoModelo, botaoImprimirCartao } from './sistema.js?v=5';

pdfjs.GlobalWorkerOptions.workerSrc = new URL('../vendor/pdfjs/pdf.worker.js', import.meta.url).href;

const CHAVE_RASCUNHO = 'lotacao.rascunho';
const TIPO = { base_comum: ['Base comum', 'lt-base'], tecnica: ['Técnica', 'lt-tec'], diversificada: ['Diversificada', 'lt-div'] };

let leitura = null;            // { cursos, matrizes, ignoradas }
let nomeArquivo = '';
/* "curso|série|componente|semestre" -> nome do professor */
const indicacoes = new Map(JSON.parse(localStorage.getItem(CHAVE_RASCUNHO) || '[]'));
const salvarRascunho = () => localStorage.setItem(CHAVE_RASCUNHO, JSON.stringify([...indicacoes]));
/* linhas inseridas à mão, por curso e série: { nome, a1, a2, p1, p2 } */
const manuais = new Map();
const manuaisDe = (curso, serie) => { const k = curso.nome + '|' + serie; if (!manuais.has(k)) manuais.set(k, []); return manuais.get(k); };

/* todos os itens que vão para a lotação: componentes da matriz (séries marcadas) + linhas inseridas */
function itensDo(curso) {
    const itens = [];
    seriesAtivas(curso).forEach(serie => {
        serie.componentes.forEach(c => itens.push({
            curso: curso.nome, serie: serie.serie, componente: c.nome, tipo: c.tipo, a1: c.a1, a2: c.a2,
            prof1: indicacoes.get(chave(curso.nome, serie.serie, c.nome, 1)) || null,
            prof2: indicacoes.get(chave(curso.nome, serie.serie, c.nome, 2)) || null,
        }));
        manuaisDe(curso, serie.serie).forEach(m => {
            if (m.nome && (m.a1 || m.a2)) itens.push({ curso: curso.nome, serie: serie.serie, componente: m.nome, tipo: 'manual', a1: m.a1 || 0, a2: m.a2 || 0, prof1: m.p1 || null, prof2: m.p2 || null });
        });
    });
    return itens;
}

/* séries que serão geradas, por curso (marcadas conforme o cabeçalho "TURMAS INICIADAS EM" da matriz) */
const escolhidas = new Map();
const seriesAtivas = curso => curso.series.filter(s => (escolhidas.get(curso.nome) || new Set()).has(s.serie));
const chave = (curso, serie, componente, sem) => curso + '|' + serie + '|' + componente + '|' + sem;

$('arquivoPdf').addEventListener('change', () => {
    $('btLer').disabled = !$('arquivoPdf').files[0];
    leitura = null;
    $('resultado').hidden = true;
    $('vazio').hidden = false;
    $('erroLeitura').hidden = true;
});

$('btLer').addEventListener('click', async () => {
    const f = $('arquivoPdf').files[0];
    if (!f) return;
    const bt = $('btLer');
    bt.disabled = true;
    bt.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Lendo as matrizes…';
    try {
        const paginas = await lerPaginasDoPdf(pdfjs, new Uint8Array(await f.arrayBuffer()));
        leitura = interpretarDocumento(paginas);
        nomeArquivo = f.name;
        if (!leitura.cursos.length) throw new Error('Não encontrei nenhuma matriz neste PDF. Confira se é o arquivo das matrizes da escola.');
        $('vazio').hidden = true;
        $('resultado').hidden = false;
        $('avisoSalvar').textContent = '';
        renderTudo();
    } catch (erro) {
        leitura = null;
        $('resultado').hidden = true;
        $('vazio').hidden = false;
        $('erroLeitura').textContent = erro.message || 'Não consegui ler este PDF.';
        $('erroLeitura').hidden = false;
    } finally {
        bt.disabled = false;
        bt.innerHTML = '<i class="bi bi-file-earmark-text me-1"></i>Ler as matrizes';
    }
});

$('btImprimir').addEventListener('click', () => window.print());

function renderTudo() {
    leitura.cursos.forEach(c => { if (!escolhidas.has(c.nome)) escolhidas.set(c.nome, new Set(c.series.filter(s => s.naTurma).map(s => s.serie))); });
    const total = leitura.cursos.reduce((t, c) => t + seriesAtivas(c).length, 0);
    $('resumoLeitura').textContent = leitura.cursos.length + ' curso(s) · ' + total + ' série(s)';
    $('resumoDetalhe').textContent = leitura.matrizes + ' matriz(es) lida(s) de ' + nomeArquivo;

    const ign = $('avisoIgnoradas');
    ign.hidden = !leitura.ignoradas.length;
    if (leitura.ignoradas.length) {
        ign.textContent = 'Páginas que não são matriz e foram ignoradas: ' + leitura.ignoradas.map(i => 'página ' + i.pagina).join(', ') + '.';
    }

    const lista = $('cursosLista');
    lista.replaceChildren();
    leitura.cursos.forEach(curso => lista.append(cursoCard(curso)));
    renderIndividual();
}

function cursoCard(curso) {
    const origem = curso.documentos.length > 1
        ? 'Junta ' + curso.documentos.length + ' matrizes (páginas ' + curso.documentos.map(d => d.pagina).join(' e ') + ')'
        : 'Página ' + curso.documentos[0].pagina + ' · ' + curso.documentos[0].series + ' série(s) na matriz';
    const bloco = el('section', { className: 'mb-4' });
    bloco.append(el('div', { className: 'lt-barra' }, el('h3', { textContent: curso.nome })));
    bloco.append(el('div', { className: 'lt-obs mb-2', textContent: origem + (curso.cursoNovo ? ' · curso novo' : '') }));
    bloco.append(seletorSeries(curso));
    seriesAtivas(curso).forEach(serie => bloco.append(serieCard(curso, serie)));
    return bloco;
}

/* Caixas para escolher quais séries gerar deste curso */
function seletorSeries(curso) {
    const marcadas = escolhidas.get(curso.nome);
    const linha = el('div', { className: 'd-flex flex-wrap align-items-center gap-3 mb-3 no-print' },
        el('strong', { className: 'small', textContent: 'Séries a gerar:' }));
    curso.series.forEach(serie => {
        const caixa = el('input', { type: 'checkbox', className: 'form-check-input me-1', checked: marcadas.has(serie.serie) });
        caixa.addEventListener('change', () => {
            if (caixa.checked) marcadas.add(serie.serie); else marcadas.delete(serie.serie);
            renderTudo();
        });
        linha.append(el('label', { className: 'form-check-label d-flex align-items-center small' }, caixa,
            document.createTextNode(serie.serie + 'ª série' + (serie.naTurma ? '' : ' (não consta nas turmas)'))));
    });
    return linha;
}

function serieCard(curso, serie) {
    const tot1 = serie.componentes.reduce((t, c) => t + c.a1, 0);
    const tot2 = serie.componentes.reduce((t, c) => t + c.a2, 0);
    const linhas = [...serie.componentes.map(c => linhaComponente(curso, serie, c)), ...manuaisDe(curso, serie.serie).map(m => linhaManual(curso, serie, m))];
    const corpo = el('tbody', {}, ...(linhas.length ? linhas : [tabelaVazia(6)]));
    const tabela = el('table', { className: 'table table-sm align-middle mb-0' }, cabecalhoTabela(), corpo);
    const inserir = el('button', { type: 'button', className: 'btn btn-outline-success btn-sm mt-2 no-print', innerHTML: '<i class="bi bi-plus-lg me-1"></i>Inserir linha' });
    inserir.addEventListener('click', () => { manuaisDe(curso, serie.serie).push({ nome: '', a1: 0, a2: 0, p1: '', p2: '' }); renderTudo(); });

    const cartao = el('div', { className: 'lt-prof' });
    cartao.append(el('div', { className: 'lt-prof-cab' },
        el('h4', { textContent: serie.serie + 'ª série' }),
        el('small', { className: 'lt-obs', textContent: tot1 + ' aulas/sem (1º) · ' + tot2 + ' aulas/sem (2º)' })));
    if (!serie.conferido) {
        cartao.append(el('div', { className: 'lt-aviso lt-alerta mb-2', textContent: 'Atenção: a soma não bate com os subtotais desta série. Confira a matriz original.' }));
    }
    cartao.append(el('div', { className: 'table-responsive' }, tabela), inserir);
    return cartao;
}

/* Linha inserida à mão: componente, aulas por semana e professor de cada semestre */
function linhaManual(curso, serie, m) {
    const nome = el('input', { type: 'text', className: 'form-control form-control-sm', placeholder: 'Nome do componente', value: m.nome, maxLength: 160 });
    nome.addEventListener('input', () => { m.nome = nome.value.trim(); renderIndividual(); });
    const numero = (campo) => {
        const i = el('input', { type: 'number', min: 0, max: 99, className: 'form-control form-control-sm text-center', value: m[campo] || '' });
        i.style.width = '76px';
        i.addEventListener('input', () => { m[campo] = Math.max(0, Math.min(99, Number(i.value) || 0)); renderIndividual(); });
        return i;
    };
    const professor = (campo) => {
        const sel = el('select', { className: 'form-select form-select-sm' });
        sel.append(el('option', { value: '', textContent: '— indicar —' }));
        [...new Set([...lerProfs(), m[campo]].filter(Boolean))].sort((a, b) => a.localeCompare(b, 'pt-BR')).forEach(n => sel.append(el('option', { value: n, textContent: n })));
        sel.value = m[campo] || '';
        sel.addEventListener('change', () => { m[campo] = sel.value; renderIndividual(); });
        return sel;
    };
    const remover = el('button', { type: 'button', className: 'btn btn-link btn-sm text-danger p-0 mt-1', textContent: 'remover linha' });
    remover.addEventListener('click', () => {
        const lista = manuaisDe(curso, serie.serie);
        lista.splice(lista.indexOf(m), 1);
        renderTudo();
    });
    return el('tr', {},
        el('td', {}, nome, remover),
        el('td', {}, el('span', { className: 'lt-tag lt-tec', textContent: 'Manual' })),
        el('td', { className: 'text-center' }, numero('a1')),
        el('td', { className: 'text-center' }, numero('a2')),
        el('td', {}, professor('p1')),
        el('td', {}, professor('p2')));
}

function cabecalhoTabela() {
    return el('thead', {}, el('tr', {},
        el('th', { textContent: 'Componente' }),
        el('th', { textContent: 'Tipo' }),
        el('th', { className: 'text-center', textContent: 'Aulas/sem · 1º' }),
        el('th', { className: 'text-center', textContent: 'Aulas/sem · 2º' }),
        el('th', { textContent: 'Professor(a) · 1º sem' }),
        el('th', { textContent: 'Professor(a) · 2º sem' })));
}

function linhaComponente(curso, serie, c) {
    const [rotulo, classe] = TIPO[c.tipo] || TIPO.base_comum;
    const sel1 = seletorProfessor(curso, serie, c, 1, c.a1 > 0);
    const sel2 = seletorProfessor(curso, serie, c, 2, c.a2 > 0);
    sel1.addEventListener('change', () => {
        const nome = sel1.value;
        // ao escolher o professor do 1º semestre, o 2º recebe o mesmo (e pode ser trocado depois)
        if (nome && c.a2 > 0) {
            sel2.value = nome;
            indicacoes.set(chave(curso.nome, serie.serie, c.nome, 2), nome);
        }
        registrarEscolha(curso, serie, c, 1, sel1.value);
        if (nome && c.a2 > 0) registrarEscolha(curso, serie, c, 2, nome);
    });
    sel2.addEventListener('change', () => registrarEscolha(curso, serie, c, 2, sel2.value));
    return el('tr', {},
        el('td', { textContent: c.nome }),
        el('td', {}, el('span', { className: 'lt-tag ' + classe, textContent: rotulo })),
        el('td', { className: 'text-center fw-bold', textContent: c.a1 || '—' }),
        el('td', { className: 'text-center fw-bold', textContent: c.a2 || '—' }),
        el('td', { style: 'min-width:200px' }, sel1),
        el('td', { style: 'min-width:200px' }, sel2));
}

function seletorProfessor(curso, serie, c, sem, ativo) {
    const k = chave(curso.nome, serie.serie, c.nome, sem);
    const sel = el('select', { className: 'form-select form-select-sm', disabled: !ativo });
    sel.setAttribute('aria-label', 'Professor do ' + sem + 'º semestre · ' + c.nome);
    sel.append(el('option', { value: '', textContent: ativo ? '— indicar —' : '—' }));
    const opcoes = new Set(lerProfs());
    if (indicacoes.get(k)) opcoes.add(indicacoes.get(k));
    [...opcoes].sort((a, b) => a.localeCompare(b, 'pt-BR')).forEach(n => sel.append(el('option', { value: n, textContent: n })));
    sel.value = indicacoes.get(k) || '';
    return sel;
}

function registrarEscolha(curso, serie, c, sem, nome) {
    const k = chave(curso.nome, serie.serie, c.nome, sem);
    if (nome) indicacoes.set(k, nome); else indicacoes.delete(k);
    salvarRascunho();
    renderIndividual();
}

/* Lotação individual: por professor, com o semestre de cada aula */
function renderIndividual() {
    const area = $('individual');
    area.replaceChildren();
    $('secIndividual').hidden = false;
    const itens = leitura.cursos.flatMap(curso => itensDo(curso));
    const nomes = [...new Set(itens.flatMap(i => [i.prof1, i.prof2]).filter(Boolean))].sort((a, b) => a.localeCompare(b, 'pt-BR'));
    if (!nomes.length) {
        area.append(el('p', { className: 'lt-obs mb-0', textContent: 'Nenhum professor indicado ainda. Escolha os professores nas tabelas acima.' }));
        return;
    }
    nomes.forEach(nome => {
        const cartao = el('div', { className: 'mb-4 cartao-imprimivel' });
        cartao.append(el('div', { className: 'd-flex justify-content-end mb-2' }, botaoImprimirCartao(cartao)));
        cartao.append(cartaoModelo(nome, linhasDoProfessor(itens, nome)));
        area.append(cartao);
    });
}

/* Salvar: uma lotação por curso, com todas as séries e o professor de cada componente */
$('btSalvar').addEventListener('click', () => {
    if (!leitura) return;
    const agora = new Date().toISOString();
    const novas = leitura.cursos.filter(curso => seriesAtivas(curso).length).map(curso => {
        const itens = itensDo(curso).map(({ curso: _c, ...resto }) => resto);
        return { id: Date.now().toString(36) + Math.random().toString(36).slice(2, 7), curso: curso.nome, fonte: nomeArquivo, criado_em: agora, itens };
    });
    try {
        gravarLots([...lerLots(), ...novas]);
    } catch (erro) {
        $('avisoSalvar').textContent = 'Não consegui salvar neste navegador (espaço cheio?).';
        $('avisoSalvar').className = 'lt-erro mt-2';
        return;
    }
    $('avisoSalvar').className = 'lt-obs mt-2';
    $('avisoSalvar').innerHTML = '';
    $('avisoSalvar').append(el('span', { className: 'text-success fw-bold', textContent: novas.length + ' lotação(ões) salva(s). ' }),
        el('a', { href: 'lotacoes.html', textContent: 'Ver as lotações geradas' }));
});
