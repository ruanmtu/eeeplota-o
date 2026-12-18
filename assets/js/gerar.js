/* Gerar lotação · lê as matrizes (um PDF com vários cursos), mostra tudo numa página e salva as lotações neste navegador. */
import * as pdfjs from '../vendor/pdfjs/pdf.js';
import { lerPaginasDoPdf, interpretarDocumento } from './lotacao_pdf.js?v=4';
import { $, el, lerProfs, lerLots, gravarLots, tabelaVazia, porProfessor, tabelaPorSemestre, botaoImprimirCartao } from './sistema.js?v=4';

pdfjs.GlobalWorkerOptions.workerSrc = new URL('../vendor/pdfjs/pdf.worker.js', import.meta.url).href;

const CHAVE_RASCUNHO = 'lotacao.rascunho';
const TIPO = { base_comum: ['Base comum', 'lt-base'], tecnica: ['Técnica', 'lt-tec'], diversificada: ['Diversificada', 'lt-div'] };

let leitura = null;            // { cursos, matrizes, ignoradas }
let nomeArquivo = '';
/* "curso|série|componente|semestre" -> nome do professor */
const indicacoes = new Map(JSON.parse(localStorage.getItem(CHAVE_RASCUNHO) || '[]'));
const salvarRascunho = () => localStorage.setItem(CHAVE_RASCUNHO, JSON.stringify([...indicacoes]));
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
    const linhas = serie.componentes.map(c => linhaComponente(curso, serie, c));
    const corpo = el('tbody', {}, ...(linhas.length ? linhas : [tabelaVazia(6)]));
    const tabela = el('table', { className: 'table table-sm align-middle mb-0' }, cabecalhoTabela(), corpo);

    const cartao = el('div', { className: 'lt-prof' });
    cartao.append(el('div', { className: 'lt-prof-cab' },
        el('h4', { textContent: serie.serie + 'ª série' }),
        el('small', { className: 'lt-obs', textContent: tot1 + ' aulas/sem (1º) · ' + tot2 + ' aulas/sem (2º)' })));
    if (!serie.conferido) {
        cartao.append(el('div', { className: 'lt-aviso lt-alerta mb-2', textContent: 'Atenção: a soma não bate com os subtotais desta série. Confira a matriz original.' }));
    }
    cartao.append(el('div', { className: 'table-responsive' }, tabela));
    return cartao;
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
    const itens = [];
    leitura.cursos.forEach(curso => seriesAtivas(curso).forEach(serie => serie.componentes.forEach(c => {
        [[1, c.a1], [2, c.a2]].forEach(([sem, aulas]) => {
            const nome = indicacoes.get(chave(curso.nome, serie.serie, c.nome, sem));
            if (nome && aulas) itens.push({ prof: nome, curso: curso.nome, serie: serie.serie, componente: c.nome, sem, aulas });
        });
    })));
    if (!itens.length) {
        area.append(el('p', { className: 'lt-obs mb-0', textContent: 'Nenhum professor indicado ainda. Escolha os professores nas tabelas acima.' }));
        return;
    }
    const porProf = new Map();
    itens.forEach(i => { if (!porProf.has(i.prof)) porProf.set(i.prof, []); porProf.get(i.prof).push(i); });
    [...porProf.entries()].sort((a, b) => a[0].localeCompare(b[0], 'pt-BR')).forEach(([nome, lista]) => {
        const t1 = lista.filter(i => i.sem === 1).reduce((t, i) => t + i.aulas, 0);
        const t2 = lista.filter(i => i.sem === 2).reduce((t, i) => t + i.aulas, 0);
        const cartao = el('div', { className: 'lt-prof cartao-imprimivel' });
        cartao.append(el('div', { className: 'lt-prof-cab' }, el('h4', { textContent: nome }),
            el('small', { className: 'lt-obs', textContent: 'Total por semana: ' + t1 + ' aulas (1º sem) · ' + t2 + ' (2º sem)' }), botaoImprimirCartao(cartao)));
        cartao.append(
            el('div', { className: 'table-responsive' }, el('table', { className: 'table table-sm align-middle mb-0' },
                el('thead', {}, el('tr', {}, el('th', { textContent: 'Curso' }), el('th', { textContent: 'Série' }), el('th', { textContent: 'Componente' }),
                    el('th', { className: 'text-center', textContent: 'Semestre' }), el('th', { className: 'text-center', textContent: 'Aulas/sem' }))),
                el('tbody', {}, ...lista.map(i => el('tr', {},
                    el('td', { textContent: i.curso }), el('td', { textContent: i.serie + 'ª' }), el('td', { textContent: i.componente }),
                    el('td', { className: 'text-center', textContent: i.sem + 'º' }), el('td', { className: 'text-center fw-bold', textContent: i.aulas })))))));
        area.append(cartao);
    });
}

/* Salvar: uma lotação por curso, com todas as séries e o professor de cada componente */
$('btSalvar').addEventListener('click', () => {
    if (!leitura) return;
    const agora = new Date().toISOString();
    const novas = leitura.cursos.filter(curso => seriesAtivas(curso).length).map(curso => {
        const itens = [];
        seriesAtivas(curso).forEach(serie => serie.componentes.forEach(c => itens.push({
            serie: serie.serie, componente: c.nome, tipo: c.tipo, a1: c.a1, a2: c.a2,
            prof1: indicacoes.get(chave(curso.nome, serie.serie, c.nome, 1)) || null,
            prof2: indicacoes.get(chave(curso.nome, serie.serie, c.nome, 2)) || null,
        })));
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
