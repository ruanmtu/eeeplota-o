/* Lotação por PDF · tela. Lê o PDF no navegador, mostra a tabela e a lotação dos professores. */
import * as pdfjs from '../vendor/pdfjs/pdf.js';
import { interpretarItens, montarLotacao, lerItensDoPdf } from './lotacao_pdf.js';

pdfjs.GlobalWorkerOptions.workerSrc = new URL('../vendor/pdfjs/pdf.worker.js', import.meta.url).href;

const $ = id => document.getElementById(id);
const el = (tag, props = {}, ...filhos) => {
    const n = document.createElement(tag);
    Object.assign(n, props);
    filhos.forEach(f => n.append(f));
    return n;
};
const TIPO = { base_comum: ['Base comum', 'lt-base'], tecnica: ['Técnica', 'lt-tec'], diversificada: ['Diversificada', 'lt-div'] };
const fmt = n => Number(n).toLocaleString('pt-BR');
const CHAVE_PROFS = 'lotacao.professores';
const CHAVE_INDICA = 'lotacao.indicacoes';

let leitura = null;       // resultado da interpretação do PDF (fica só nesta página)
let nomeArquivo = '';
let ultimoJson = null;
const indicacoes = new Map(JSON.parse(localStorage.getItem(CHAVE_INDICA) || '[]'));   // "série|disciplina" -> professor

function professores() {
    return $('txtProfs').value.split('\n').map(s => s.trim()).filter(Boolean);
}

$('txtProfs').value = localStorage.getItem(CHAVE_PROFS) || '';
$('txtProfs').addEventListener('input', () => {
    localStorage.setItem(CHAVE_PROFS, $('txtProfs').value);
    if (leitura) atualizar();
});

function salvarIndicacoes() {
    localStorage.setItem(CHAVE_INDICA, JSON.stringify([...indicacoes]));
}

$('arquivoPdf').addEventListener('change', () => {
    const ok = !!$('arquivoPdf').files[0];
    ['selSerie', 'selSemestre', 'inpCurso', 'btLer'].forEach(id => $(id).disabled = !ok);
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

function escolhas() {
    const sem = $('selSemestre').value === 'both' ? [1, 2] : [Number($('selSemestre').value)];
    return { serie: Number($('selSerie').value), semestres: sem };
}

function atualizar() {
    const { serie, semestres } = escolhas();
    const lot = montarLotacao(leitura, { serie, semestres, fonte: nomeArquivo });
    lot.curso = $('inpCurso').value.trim() || leitura.curso;
    ultimoJson = lot;

    const conf = $('conferencia');
    conf.className = 'lt-aviso mb-3 ' + (leitura.divergencias.length ? 'lt-alerta' : 'lt-ok');
    conf.textContent = leitura.divergencias.length
        ? 'Atenção: a soma das linhas não bate com os subtotais do PDF (' + leitura.divergencias.length + ' diferença(s)). Confira a tabela original antes de usar. ' + leitura.divergencias.slice(0, 3).join(' · ')
        : 'Conferido: a soma de cada série e semestre bate com os subtotais impressos no PDF.';

    $('tituloRes').textContent = lot.curso;
    const semTxt = semestres.length === 2 ? '1º e 2º semestres' : semestres[0] + 'º semestre';
    $('subRes').textContent = serie + 'ª série · ' + semTxt + ' · ' + lot.disciplinas.length + ' disciplinas · ' + fmt(lot.totais.horas_aula_total) + ' horas-aula';

    renderTabela(lot, semestres);
    renderLotacao(lot, serie);
    $('jsonPre').textContent = JSON.stringify(lot, null, 2);
}

function renderTabela(lot, semestres) {
    const cab = $('cabTabela');
    cab.replaceChildren();
    const linha1 = el('tr', {}, el('th', { rowSpan: 2, textContent: 'Disciplina' }), el('th', { rowSpan: 2, textContent: 'Tipo' }));
    const linha2 = el('tr');
    semestres.forEach(s => {
        linha1.append(el('th', { colSpan: 2, className: 'text-center', textContent: s + 'º semestre' }));
        linha2.append(el('th', { className: 'text-center small', textContent: 'aulas/sem' }), el('th', { className: 'text-center small', textContent: 'h/a' }));
    });
    linha1.append(el('th', { rowSpan: 2, className: 'text-center', textContent: 'Total h/a' }));
    cab.append(linha1, linha2);

    const corpo = $('corpoTabela');
    corpo.replaceChildren();
    lot.disciplinas.forEach(d => {
        const tr = el('tr');
        const [rotulo, classe] = TIPO[d.tipo] || TIPO.base_comum;
        tr.append(el('td', { textContent: d.nome }), el('td', {}, el('span', { className: 'lt-tag ' + classe, textContent: rotulo })));
        semestres.forEach(s => {
            const x = d.semestres.find(y => y.semestre === s);
            tr.append(el('td', { className: 'text-center fw-bold', textContent: x ? x.aulas_semana : '—' }),
                      el('td', { className: 'text-center', textContent: x ? x.horas_aula : '—' }));
        });
        tr.append(el('td', { className: 'text-center fw-bold', textContent: d.horas_aula_total }));
        corpo.append(tr);
    });

    const rod = $('rodapeTabela');
    rod.replaceChildren();
    const tr = el('tr', { className: 'lt-total' }, el('th', { colSpan: 2, textContent: 'Total' }));
    semestres.forEach(s => {
        const t = lot.totais.por_semestre.find(y => y.semestre === s);
        tr.append(el('th', { className: 'text-center', textContent: t.aulas_semana }), el('th', { className: 'text-center', textContent: fmt(t.horas_aula) }));
    });
    tr.append(el('th', { className: 'text-center', textContent: fmt(lot.totais.horas_aula_total) }));
    rod.append(tr);
}

/** Lotação: o gestor escolhe o professor de cada disciplina da série */
function renderLotacao(lot, serie) {
    const corpo = $('corpoLotacao');
    corpo.replaceChildren();
    const nomes = professores();
    lot.disciplinas.forEach(d => {
        const chave = serie + '|' + d.nome;
        const sel = el('select', { className: 'form-select form-select-sm' });
        sel.setAttribute('aria-label', 'Professor responsável por ' + d.nome);
        sel.append(el('option', { value: '', textContent: '— indicar —' }));
        const opcoes = [...new Set([...nomes, indicacoes.get(chave)].filter(Boolean))];
        opcoes.forEach(n => sel.append(el('option', { value: n, textContent: n })));
        sel.value = indicacoes.get(chave) || '';
        sel.addEventListener('change', () => {
            if (sel.value) indicacoes.set(chave, sel.value); else indicacoes.delete(chave);
            salvarIndicacoes();
            atualizar();
        });
        corpo.append(el('tr', {}, el('td', { textContent: d.nome }), el('td', { className: 'text-center', textContent: d.horas_aula_total }), el('td', {}, sel)));
        d.professor = indicacoes.get(chave) || null;
    });

    const porProf = new Map();
    lot.disciplinas.forEach(d => {
        if (!d.professor) return;
        const v = porProf.get(d.professor) || { professor: d.professor, disciplinas: [], horas_aula_total: 0 };
        v.disciplinas.push(d.nome);
        v.horas_aula_total += d.horas_aula_total;
        porProf.set(d.professor, v);
    });
    lot.lotacao = [...porProf.values()].sort((a, b) => a.professor.localeCompare(b.professor, 'pt-BR'));

    const indicadas = lot.disciplinas.filter(d => d.professor).length;
    $('resumoProf').textContent = indicadas + ' de ' + lot.disciplinas.length + ' disciplinas com professor indicado · ' + lot.lotacao.length + ' professor(es)';
}

$('btBaixar').addEventListener('click', () => {
    if (!ultimoJson) return;
    const blob = new Blob([JSON.stringify(ultimoJson, null, 2)], { type: 'application/json;charset=utf-8' });
    const a = el('a', { href: URL.createObjectURL(blob), download: 'lotacao-' + ultimoJson.serie + 'a-serie.json' });
    document.body.append(a);
    a.click();
    a.remove();
});
