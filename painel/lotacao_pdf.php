<?php
/* Lotação por PDF: lê a matriz curricular (modelo com colunas S e T por semestre e série) e mostra as disciplinas
   com aulas por semana e horas-aula da série e dos semestres escolhidos. A leitura roda no navegador:
   o PDF não sai do computador de quem envia. Gera um JSON para preencher a lotação. */
require __DIR__ . '/../includes/app.php';
exigir('config');

$titulo = 'Lotação por PDF';
$subtitulo = 'Envie a matriz curricular, escolha a série e o semestre, e veja as disciplinas com aulas por semana e horas-aula.';
$menu = 'lotacao_pdf';
require __DIR__ . '/../includes/layout_topo.php';
?>
<style>
.lp-card { border-radius: 14px; }
.lp-passo { display: flex; align-items: center; gap: 10px; font-weight: 700; color: var(--verde-escuro, #0b4a20); margin: 14px 0 8px; }
.lp-passo:first-child { margin-top: 0; }
.lp-n { width: 26px; height: 26px; border-radius: 50%; display: inline-grid; place-items: center; background: var(--verde-vivo, #1f9a3a); color: #fff; font-size: .85rem; }
.lp-obs { color: var(--cinza, #6a786f); font-size: .8rem; }
.lp-tag { font-size: .72rem; font-weight: 700; border-radius: 999px; padding: 2px 9px; white-space: nowrap; }
.lp-base { background: var(--verde-claro, #e7f4ea); color: var(--verde-escuro, #0b4a20); }
.lp-tec { background: var(--laranja-claro, #fff1e3); color: var(--laranja-escuro, #d4650a); }
.lp-div { background: #eef0ff; color: #3b3f9a; }
.lp-total th { border-top: 2px solid var(--verde-vivo, #1f9a3a); }
.lp-ok { border-left: 4px solid var(--verde-vivo, #1f9a3a); background: var(--verde-claro, #e7f4ea); }
.lp-alerta { border-left: 4px solid var(--laranja, #f07c12); background: var(--laranja-claro, #fff1e3); }
.lp-aviso { border-radius: 12px; padding: 12px 14px; font-size: .9rem; }
pre.lp-json { background: #0f1f14; color: #d8f3df; border-radius: 12px; padding: 14px; max-height: 420px; overflow: auto; font-size: .8rem; }
</style>

<div class="row g-4">
    <div class="col-lg-4">
        <form class="card lp-card p-4" id="formLotacao" onsubmit="return false">
            <div class="lp-passo"><span class="lp-n">1</span>PDF da matriz</div>
            <input class="form-control mb-1" type="file" id="arquivoPdf" accept="application/pdf,.pdf">
            <small class="lp-obs d-block mb-3">Modelo com 1ª, 2ª e 3ª séries, 1º e 2º semestre (colunas S e T). A leitura acontece no seu navegador.</small>

            <div class="lp-passo"><span class="lp-n">2</span>Série</div>
            <select class="form-select mb-3" id="selSerie" disabled>
                <option value="1">1ª série</option>
                <option value="2">2ª série</option>
                <option value="3">3ª série</option>
            </select>

            <div class="lp-passo"><span class="lp-n">3</span>Semestre</div>
            <select class="form-select mb-3" id="selSemestre" disabled>
                <option value="both">1º e 2º semestres</option>
                <option value="1">1º semestre</option>
                <option value="2">2º semestre</option>
            </select>

            <div class="lp-passo"><span class="lp-n">4</span>Nome do curso</div>
            <input class="form-control mb-3" type="text" id="inpCurso" placeholder="Preenchido ao ler o PDF" disabled>

            <button class="btn btn-primary w-100" type="button" id="btLer" disabled><i class="bi bi-file-earmark-text me-1"></i>Ler o PDF</button>
        </form>
    </div>

    <div class="col-lg-8">
        <div class="card lp-card p-4" id="areaResultado">
            <div class="text-center py-4" id="vazio">
                <i class="bi bi-filetype-pdf" style="font-size:2.4rem;color:var(--verde-vivo,#1f9a3a)"></i>
                <h3 class="h5 mt-2" style="font-family:var(--titulo,system-ui);font-weight:800">Nenhum PDF lido ainda</h3>
                <p class="lp-obs mb-0">Escolha o arquivo e clique em Ler o PDF. Depois, a tabela mostra as disciplinas da série e dos semestres escolhidos.</p>
            </div>
            <div id="resultado" hidden>
                <div id="conferencia" class="lp-aviso mb-3"></div>
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                    <div>
                        <h2 class="h5 mb-1" id="tituloRes" style="font-family:var(--titulo,system-ui);font-weight:800"></h2>
                        <small class="lp-obs" id="subRes"></small>
                    </div>
                    <button class="btn btn-success btn-sm" type="button" id="btBaixar"><i class="bi bi-download me-1"></i>Baixar JSON</button>
                </div>
                <div class="table-responsive">
                    <table class="table table-sm align-middle">
                        <thead id="cabTabela"></thead>
                        <tbody id="corpoTabela"></tbody>
                        <tfoot id="rodapeTabela"></tfoot>
                    </table>
                </div>
                <section class="mt-4 pt-3 border-top" id="secLotacao">
                    <h3 class="h5 mb-1" style="font-family:var(--titulo,system-ui);font-weight:800">Lotação dos professores</h3>
                    <p class="lp-obs mb-3">Passo depois da leitura: o gestor indica qual professor fica responsável por cada disciplina desta série. Ainda não grava no sistema.</p>
                    <div class="table-responsive">
                        <table class="table table-sm align-middle">
                            <thead><tr><th>Disciplina</th><th class="text-center">Total h/a</th><th>Professor(a) responsável</th></tr></thead>
                            <tbody id="corpoLotacao"></tbody>
                        </table>
                    </div>
                    <div class="lp-obs" id="resumoProf"></div>
                    <template id="modeloProf"><select class="form-select form-select-sm"><option value="">— indicar —</option><?php foreach (q_todos("SELECT nome FROM usuarios WHERE ativo = 1 AND perfil = 'professor' ORDER BY nome") as $p): ?><option value="<?= e($p['nome']) ?>"><?= e($p['nome']) ?></option><?php endforeach; ?></select></template>
                </section>
                <details class="mt-3">
                    <summary class="lp-obs" style="cursor:pointer">Ver o JSON</summary>
                    <pre class="lp-json mt-2" id="jsonPre"></pre>
                </details>
            </div>
        </div>
    </div>
</div>

<script type="module">
import * as pdfjs from '<?= RAIZ ?>assets/vendor/pdfjs/pdf.js';
import { interpretarItens, montarLotacao, lerItensDoPdf } from '<?= RAIZ ?>assets/js/lotacao_pdf.js?v=2';

const base = '<?= RAIZ ?>assets/vendor/pdfjs/';
pdfjs.GlobalWorkerOptions.workerSrc = base + 'pdf.worker.js';

const $ = id => document.getElementById(id);
const el = (tag, props = {}, ...filhos) => {
    const n = document.createElement(tag);
    Object.assign(n, props);
    filhos.forEach(f => n.append(f));
    return n;
};
const TIPO = { base_comum: ['Base comum', 'lp-base'], tecnica: ['Técnica', 'lp-tec'], diversificada: ['Diversificada', 'lp-div'] };
const fmt = n => Number(n).toLocaleString('pt-BR');

const professores = new Map();   // "série|disciplina" -> nome do professor responsável
let leitura = null;      // resultado da interpretação do PDF (guardado na página, não é enviado)
let nomeArquivo = '';
let ultimoJson = null;

$('arquivoPdf').addEventListener('change', () => {
    const f = $('arquivoPdf').files[0];
    const ok = !!f;
    ['selSerie', 'selSemestre', 'inpCurso', 'btLer'].forEach(id => $(id).disabled = !ok);
    leitura = null;
    $('resultado').hidden = true;
    $('vazio').hidden = false;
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
        $('vazio').hidden = false;
        $('resultado').hidden = true;
        $('vazio').querySelector('p').textContent = erro.message || 'Não consegui ler este PDF.';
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
    // professor responsável por turma (série) + disciplina; guardado enquanto a página estiver aberta
    lot.disciplinas.forEach(d => { d.professor = professores.get(serie + '|' + d.nome) || null; });
    ultimoJson = lot;

    const conf = $('conferencia');
    conf.className = 'lp-aviso mb-3 ' + (leitura.divergencias.length ? 'lp-alerta' : 'lp-ok');
    conf.textContent = leitura.divergencias.length
        ? 'Atenção: a soma das linhas não bate com os subtotais do PDF (' + leitura.divergencias.length + ' diferença(s)). Confira a tabela original antes de usar. ' + leitura.divergencias.slice(0, 3).join(' · ')
        : 'Conferido: a soma de cada série e semestre bate com os subtotais impressos no PDF.';

    $('tituloRes').textContent = lot.curso;
    const semTxt = semestres.length === 2 ? '1º e 2º semestres' : semestres[0] + 'º semestre';
    $('subRes').textContent = serie + 'ª série · ' + semTxt + ' · ' + lot.disciplinas.length + ' disciplinas · ' + fmt(lot.totais.horas_aula_total) + ' horas-aula';

    // cabeçalho: uma coluna de aulas/semana e h/a por semestre escolhido, mais o total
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
        tr.append(el('td', { textContent: d.nome }), el('td', {}, el('span', { className: 'lp-tag ' + classe, textContent: rotulo })));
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
    const tr = el('tr', { className: 'lp-total' }, el('th', { colSpan: 2, textContent: 'Total' }));
    semestres.forEach(s => {
        const t = lot.totais.por_semestre.find(y => y.semestre === s);
        tr.append(el('th', { className: 'text-center', textContent: t.aulas_semana }), el('th', { className: 'text-center', textContent: fmt(t.horas_aula) }));
    });
    tr.append(el('th', { className: 'text-center', textContent: fmt(lot.totais.horas_aula_total) }));
    rod.append(tr);

    renderLotacao(lot, serie);
    $('jsonPre').textContent = JSON.stringify(lot, null, 2);
}

/** Passo 2 (gestor): indica o professor de cada disciplina da série e monta o resumo de carga por professor */
function renderLotacao(lot, serie) {
    const corpo = $('corpoLotacao');
    corpo.replaceChildren();
    lot.disciplinas.forEach(d => {
        const chave = serie + '|' + d.nome;
        const sel = $('modeloProf').content.firstElementChild.cloneNode(true);
        sel.value = professores.get(chave) || '';
        sel.setAttribute('aria-label', 'Professor responsável por ' + d.nome);
        sel.addEventListener('change', () => {
            if (sel.value) professores.set(chave, sel.value); else professores.delete(chave);
            atualizar();
        });
        corpo.append(el('tr', {}, el('td', { textContent: d.nome }), el('td', { className: 'text-center', textContent: d.horas_aula_total }), el('td', {}, sel)));
        d.professor = sel.value || null;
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
</script>
<?php require __DIR__ . '/../includes/layout_rodape.php'; ?>
