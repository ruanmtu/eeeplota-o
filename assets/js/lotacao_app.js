/* Lotação por PDF · carga horária semanal por série (turma) e lotação individual dos professores. */
import * as pdfjs from '../vendor/pdfjs/pdf.js';
import { interpretarItens, lerItensDoPdf } from './lotacao_pdf.js';

pdfjs.GlobalWorkerOptions.workerSrc = new URL('../vendor/pdfjs/pdf.worker.js', import.meta.url).href;

const $ = id => document.getElementById(id);
const el = (tag, props = {}, ...filhos) => {
    const n = document.createElement(tag);
    Object.assign(n, props);
    filhos.forEach(f => n.append(f));
    return n;
};
const TIPO = { base_comum: ['Base comum', 'lt-base'], tecnica: ['Técnica', 'lt-tec'], diversificada: ['Diversificada', 'lt-div'] };
const CHAVE_PROFS = 'lotacao.professores';
const CHAVE_INDICA = 'lotacao.indicacoes';

let leitura = null;       // matriz lida do PDF (fica só nesta página)
let nomeArquivo = '';
const indicacoes = new Map(JSON.parse(localStorage.getItem(CHAVE_INDICA) || '[]'));   // "série|componente" -> professor

function professores() {
    return $('txtProfs').value.split('\n').map(s => s.trim()).filter(Boolean);
}

function salvarIndicacoes() {
    localStorage.setItem(CHAVE_INDICA, JSON.stringify([...indicacoes]));
}

$('txtProfs').value = localStorage.getItem(CHAVE_PROFS) || '';
$('txtProfs').addEventListener('input', () => {
    localStorage.setItem(CHAVE_PROFS, $('txtProfs').value);
    if (leitura) atualizar();
});

$('arquivoPdf').addEventListener('change', () => {
    const ok = !!$('arquivoPdf').files[0];
    ['selSerie', 'selSemestre', 'inpCurso', 'btLer'].forEach(id => $(id).disabled = !ok);
    leitura = null;
    $('resultado').hidden = true;
    $('secIndividual').hidden = true;
    $('vazio').hidden = false;
    $('erroLeitura').hidden = true;
});

$('btLer').addEventListener('click', async () => {
    const f = $('arquivoPdf').files[0];
    if (!f) return;
    const bt = $('btLer');
    bt.disabled = true;
    bt.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Lendo o PDF…';
    try {
        const itens = await lerItensDoPdf(pdfjs, new Uint8Array(await f.arrayBuffer()));
        leitura = interpretarItens(itens);
        nomeArquivo = f.name;
        if (!$('inpCurso').value.trim()) $('inpCurso').value = leitura.curso;
        $('vazio').hidden = true;
        $('resultado').hidden = false;
        atualizar();
    } catch (erro) {
        leitura = null;
        $('resultado').hidden = true;
        $('secIndividual').hidden = true;
        $('vazio').hidden = false;
        $('erroLeitura').textContent = erro.message || 'Não consegui ler este PDF.';
        $('erroLeitura').hidden = false;
    } finally {
        bt.disabled = false;
        bt.innerHTML = '<i class="bi bi-file-earmark-text me-1"></i>Ler o PDF';
    }
});

['selSerie', 'selSemestre', 'inpCurso'].forEach(id => $(id).addEventListener('change', () => leitura && atualizar()));
$('inpCurso').addEventListener('input', () => leitura && atualizar());
$('btImprimir').addEventListener('click', () => window.print());

/* aulas por semana (coluna S da matriz) de um componente, numa série e semestre */
function aulasSemana(c, serie, sem) {
    return c.valores[(serie - 1) * 4 + (sem - 1) * 2] || 0;
}

function semestresEscolhidos() {
    return $('selSemestre').value === 'both' ? [1, 2] : [Number($('selSemestre').value)];
}

function atualizar() {
    const serie = Number($('selSerie').value);
    const semestres = semestresEscolhidos();
    const lista = leitura.componentes
        .filter(c => semestres.some(s => aulasSemana(c, serie, s) > 0))
        .map(c => ({ c, aulas: semestres.map(s => aulasSemana(c, serie, s)) }));

    const conf = $('conferencia');
    conf.className = 'lt-aviso mb-3 ' + (leitura.divergencias.length ? 'lt-alerta' : 'lt-ok');
    conf.textContent = leitura.divergencias.length
        ? 'Atenção: a soma das linhas não bate com os subtotais do PDF (' + leitura.divergencias.length + ' diferença(s)). Confira a tabela original antes de usar. ' + leitura.divergencias.slice(0, 3).join(' · ')
        : 'Conferido: a soma das aulas por semana bate com os subtotais impressos no PDF.';

    const semTxt = semestres.length === 2 ? '1º e 2º semestres' : semestres[0] + 'º semestre';
    const totais = semestres.map(s => lista.reduce((t, x) => t + aulasSemana(x.c, serie, s), 0));
    $('tituloRes').textContent = $('inpCurso').value.trim() || leitura.curso;
    $('subRes').textContent = serie + 'ª série · ' + semTxt + ' · ' + lista.length + ' componentes · ' + totais.map((t, i) => t + ' aulas/sem (' + semestres[i] + 'º)').join(' · ');

    renderTabela(lista, semestres, totais);
    renderLotacao(lista, serie);
    renderIndividual();
    $('secIndividual').hidden = false;
}

function renderTabela(lista, semestres, totais) {
    const cab = $('cabTabela');
    cab.replaceChildren();
    cab.append(el('tr', {}, el('th', { textContent: 'Componente' }), el('th', { textContent: 'Tipo' }),
        ...semestres.map(s => el('th', { className: 'text-center', textContent: 'Aulas/sem · ' + s + 'º sem' }))));

    const corpo = $('corpoTabela');
    corpo.replaceChildren();
    lista.forEach(({ c, aulas }) => {
        const [rotulo, classe] = TIPO[c.tipo] || TIPO.base_comum;
        corpo.append(el('tr', {},
            el('td', { textContent: c.nome }),
            el('td', {}, el('span', { className: 'lt-tag ' + classe, textContent: rotulo })),
            ...aulas.map(a => el('td', { className: 'text-center fw-bold', textContent: a || '—' }))));
    });

    const rod = $('rodapeTabela');
    rod.replaceChildren();
    rod.append(el('tr', { className: 'lt-total' }, el('th', { colSpan: 2, textContent: 'Total por semana' }),
        ...totais.map(t => el('th', { className: 'text-center', textContent: t }))));
}

/* Escolha do professor de cada componente da série */
function renderLotacao(lista, serie) {
    const corpo = $('corpoLotacao');
    corpo.replaceChildren();
    const nomes = professores();
    lista.forEach(({ c, aulas }) => {
        const chave = serie + '|' + c.nome;
        const sel = el('select', { className: 'form-select form-select-sm' });
        sel.setAttribute('aria-label', 'Professor responsável por ' + c.nome);
        sel.append(el('option', { value: '', textContent: '— indicar —' }));
        [...new Set([...nomes, indicacoes.get(chave)].filter(Boolean))].forEach(n => sel.append(el('option', { value: n, textContent: n })));
        sel.value = indicacoes.get(chave) || '';
        sel.addEventListener('change', () => {
            if (sel.value) indicacoes.set(chave, sel.value); else indicacoes.delete(chave);
            salvarIndicacoes();
            atualizar();
        });
        corpo.append(el('tr', {}, el('td', { textContent: c.nome }),
            el('td', { className: 'text-center', textContent: aulas.map(a => a || '—').join(' / ') }),
            el('td', {}, sel)));
    });

    const indicadas = lista.filter(({ c }) => indicacoes.has(serie + '|' + c.nome)).length;
    $('resumoProf').textContent = indicadas + ' de ' + lista.length + ' componentes com professor indicado nesta série.';
}

/* Lotação individual: uma tabela por professor, com todas as séries que ele assumiu */
function renderIndividual() {
    const porProf = new Map();
    for (const [chave, prof] of indicacoes) {
        const [serieTxt, nome] = chave.split('|');
        const serie = Number(serieTxt);
        const c = leitura.componentes.find(x => x.nome === nome);
        if (!c) continue;
        const aulas = [1, 2].map(s => aulasSemana(c, serie, s));
        if (aulas.every(a => a === 0)) continue;
        if (!porProf.has(prof)) porProf.set(prof, []);
        porProf.get(prof).push({ serie, nome, aulas, tipo: c.tipo });
    }

    const area = $('individual');
    area.replaceChildren();
    if (porProf.size === 0) {
        area.append(el('p', { className: 'lt-obs mb-0', textContent: 'Nenhum professor indicado ainda. Escolha os professores na lotação acima.' }));
        return;
    }

    [...porProf.entries()].sort((a, b) => a[0].localeCompare(b[0], 'pt-BR')).forEach(([prof, itens]) => {
        itens.sort((a, b) => a.serie - b.serie || a.nome.localeCompare(b.nome, 'pt-BR'));
        const tot = [0, 0];
        itens.forEach(i => { tot[0] += i.aulas[0]; tot[1] += i.aulas[1]; });
        const cartao = el('div', { className: 'lt-prof' },
            el('div', { className: 'lt-prof-cab' },
                el('h4', { textContent: prof }),
                el('small', { className: 'lt-obs', textContent: 'Total por semana: ' + tot[0] + ' aulas (1º sem) · ' + tot[1] + ' aulas (2º sem)' })));
        const tabela = el('table', { className: 'table table-sm align-middle mb-0' },
            el('thead', {}, el('tr', {}, el('th', { textContent: 'Turma' }), el('th', { textContent: 'Componente' }),
                el('th', { className: 'text-center', textContent: 'Aulas/sem · 1º' }), el('th', { className: 'text-center', textContent: 'Aulas/sem · 2º' }))));
        const corpo = el('tbody');
        itens.forEach(i => corpo.append(el('tr', {},
            el('td', { textContent: i.serie + 'ª série' }),
            el('td', { textContent: i.nome }),
            el('td', { className: 'text-center', textContent: i.aulas[0] || '—' }),
            el('td', { className: 'text-center', textContent: i.aulas[1] || '—' }))));
        tabela.append(corpo);
        cartao.append(el('div', { className: 'table-responsive' }, tabela));
        area.append(cartao);
    });
}
