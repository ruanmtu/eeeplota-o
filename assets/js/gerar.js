/* Gerar lotação · lê a matriz no navegador, escolhe os professores e salva a lotação neste navegador. */
import * as pdfjs from '../vendor/pdfjs/pdf.js';
import { interpretarItens, lerItensDoPdf } from './lotacao_pdf.js';
import { $, el, lerProfs, lerLots, gravarLots } from './sistema.js';

pdfjs.GlobalWorkerOptions.workerSrc = new URL('../vendor/pdfjs/pdf.worker.js', import.meta.url).href;

const CHAVE_RASCUNHO = 'lotacao.rascunho';
const TIPO = { base_comum: ['Base comum', 'lt-base'], tecnica: ['Técnica', 'lt-tec'], diversificada: ['Diversificada', 'lt-div'] };

let leitura = null;
let nomeArquivo = '';
/* "série|componente" -> nome do professor */
const indicacoes = new Map(JSON.parse(localStorage.getItem(CHAVE_RASCUNHO) || '[]'));
const salvarRascunho = () => localStorage.setItem(CHAVE_RASCUNHO, JSON.stringify([...indicacoes]));

/* aulas por semana (coluna S da matriz) de um componente, numa série e semestre */
function aulasSemana(c, serie, sem) {
    return c.valores[(serie - 1) * 4 + (sem - 1) * 2] || 0;
}
const semestresEscolhidos = () => ($('selSemestre').value === 'both' ? [1, 2] : [Number($('selSemestre').value)]);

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
        leitura = interpretarItens(await lerItensDoPdf(pdfjs, new Uint8Array(await f.arrayBuffer())));
        nomeArquivo = f.name;
        if (!$('inpCurso').value.trim()) $('inpCurso').value = leitura.curso;
        $('vazio').hidden = true;
        $('resultado').hidden = false;
        $('avisoSalvar').textContent = '';
        $('btSalvar').disabled = false;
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

function atualizar() {
    const serie = Number($('selSerie').value);
    const semestres = semestresEscolhidos();
    const lista = leitura.componentes
        .filter(c => semestres.some(s => aulasSemana(c, serie, s) > 0))
        .map(c => ({ c, aulas: semestres.map(s => aulasSemana(c, serie, s)) }));

    const conf = $('conferencia');
    conf.className = 'lt-aviso mb-3 ' + (leitura.divergencias.length ? 'lt-alerta' : 'lt-ok');
    conf.textContent = leitura.divergencias.length
        ? 'Atenção: a soma das linhas não bate com os subtotais do PDF (' + leitura.divergencias.length + ' diferença(s)). Confira a tabela original antes de salvar. ' + leitura.divergencias.slice(0, 3).join(' · ')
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
        corpo.append(el('tr', {}, el('td', { textContent: c.nome }),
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
    const profs = lerProfs().sort((a, b) => a.localeCompare(b, 'pt-BR'));
    $('avisoSemProfs').hidden = profs.length > 0;
    const corpo = $('corpoLotacao');
    corpo.replaceChildren();
    lista.forEach(({ c, aulas }) => {
        const chave = serie + '|' + c.nome;
        const sel = el('select', { className: 'form-select form-select-sm' });
        sel.setAttribute('aria-label', 'Professor responsável por ' + c.nome);
        sel.append(el('option', { value: '', textContent: '— indicar —' }));
        const opcoes = [...new Set([...profs, indicacoes.get(chave)].filter(Boolean))];
        opcoes.forEach(n => sel.append(el('option', { value: n, textContent: n })));
        sel.value = indicacoes.get(chave) || '';
        sel.addEventListener('change', () => {
            if (sel.value) indicacoes.set(chave, sel.value); else indicacoes.delete(chave);
            salvarRascunho();
            atualizar();
        });
        corpo.append(el('tr', {}, el('td', { textContent: c.nome }),
            el('td', { className: 'text-center', textContent: aulas.map(a => a || '—').join(' / ') }),
            el('td', {}, sel)));
    });
    const indicadas = lista.filter(({ c }) => indicacoes.has(serie + '|' + c.nome)).length;
    $('resumoProf').textContent = indicadas + ' de ' + lista.length + ' componentes com professor indicado nesta série.';
}

/* Lotação individual: uma tabela por professor, com todas as séries */
function renderIndividual() {
    const porProf = new Map();
    for (const [chave, nome] of indicacoes) {
        const [serieTxt, componente] = chave.split('|');
        const serie = Number(serieTxt);
        const c = leitura.componentes.find(x => x.nome === componente);
        if (!c) continue;
        const aulas = [1, 2].map(s => aulasSemana(c, serie, s));
        if (aulas.every(a => a === 0)) continue;
        if (!porProf.has(nome)) porProf.set(nome, []);
        porProf.get(nome).push({ serie, nome: componente, aulas });
    }
    const area = $('individual');
    area.replaceChildren();
    if (!porProf.size) {
        area.append(el('p', { className: 'lt-obs mb-0', textContent: 'Nenhum professor indicado ainda. Escolha os professores na lotação acima.' }));
        return;
    }
    [...porProf.entries()].sort((a, b) => a[0].localeCompare(b[0], 'pt-BR')).forEach(([nome, itens]) => {
        itens.sort((a, b) => a.serie - b.serie || a.nome.localeCompare(b.nome, 'pt-BR'));
        const t1 = itens.reduce((t, i) => t + i.aulas[0], 0), t2 = itens.reduce((t, i) => t + i.aulas[1], 0);
        area.append(el('div', { className: 'lt-prof' },
            el('div', { className: 'lt-prof-cab' }, el('h4', { textContent: nome }),
                el('small', { className: 'lt-obs', textContent: 'Total por semana: ' + t1 + ' aulas (1º sem) · ' + t2 + ' aulas (2º sem)' })),
            el('div', { className: 'table-responsive' }, el('table', { className: 'table table-sm align-middle mb-0' },
                el('thead', {}, el('tr', {}, el('th', { textContent: 'Turma' }), el('th', { textContent: 'Componente' }),
                    el('th', { className: 'text-center', textContent: 'Aulas/sem · 1º' }), el('th', { className: 'text-center', textContent: 'Aulas/sem · 2º' }))),
                el('tbody', {}, ...itens.map(i => el('tr', {},
                    el('td', { textContent: i.serie + 'ª série' }), el('td', { textContent: i.nome }),
                    el('td', { className: 'text-center', textContent: i.aulas[0] || '—' }),
                    el('td', { className: 'text-center', textContent: i.aulas[1] || '—' }))))))));
    });
}

/* Salvar: guarda neste navegador todas as séries com aulas e o professor de cada componente */
$('btSalvar').addEventListener('click', () => {
    if (!leitura) return;
    const itens = [];
    for (const c of leitura.componentes) {
        for (const serie of [1, 2, 3]) {
            const a1 = aulasSemana(c, serie, 1), a2 = aulasSemana(c, serie, 2);
            if (!a1 && !a2) continue;
            itens.push({ serie, componente: c.nome, tipo: c.tipo, a1, a2, professor: indicacoes.get(serie + '|' + c.nome) || null });
        }
    }
    const id = Date.now().toString(36) + Math.random().toString(36).slice(2, 6);
    const lot = { id, curso: $('inpCurso').value.trim() || leitura.curso, fonte: nomeArquivo, criado_em: new Date().toISOString(), itens };
    try {
        gravarLots([...lerLots(), lot]);
    } catch (erro) {
        $('avisoSalvar').textContent = 'Não consegui salvar neste navegador (espaço cheio?).';
        $('avisoSalvar').className = 'lt-erro';
        return;
    }
    $('avisoSalvar').className = 'lt-obs';
    $('avisoSalvar').innerHTML = '';
    $('avisoSalvar').append(el('span', { className: 'text-success fw-bold', textContent: 'Lotação salva. ' }),
        el('a', { href: 'lotacoes.html?id=' + id, textContent: 'Abrir a lotação salva' }));
});
