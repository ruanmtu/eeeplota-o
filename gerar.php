<?php
/* Gerar lotação: lê a matriz em PDF no navegador, o gestor escolhe os professores e salva a lotação. */
require __DIR__ . '/includes/app.php';
require __DIR__ . '/includes/layout.php';
$u = exigir_login();

$professores = q('esc', "SELECT id, COALESCE(NULLIF(nome_exibicao, ''), nome) AS nome FROM usuarios WHERE ativo = 1 AND perfil = 'professor' ORDER BY nome")->fetchAll();
$config = ['professores' => array_map(fn($p) => ['id' => (int)$p['id'], 'nome' => $p['nome']], $professores), 'csrf' => csrf_token()];

cabecalho('Gerar lotação', 'gerar');
?>
<h2 class="lt-titulo-pagina">Gerar lotação</h2>
<p class="lt-obs mb-3">Envie a matriz curricular em PDF. O sistema mostra quantas aulas por semana cada componente tem em cada série. Depois, escolha o professor de cada componente e salve a lotação.</p>

<div class="row g-4">
    <div class="col-lg-4 no-print">
        <form class="lt-card" id="formLotacao" onsubmit="return false">
            <div class="lt-passo"><span class="lt-n">1</span>PDF da matriz</div>
            <input class="form-control mb-1" type="file" id="arquivoPdf" accept="application/pdf,.pdf">
            <small class="lt-obs d-block mb-3">A leitura acontece no seu navegador. O PDF não é enviado para nenhum servidor.</small>

            <div class="lt-passo"><span class="lt-n">2</span>Série (turma)</div>
            <select class="form-select mb-3" id="selSerie" disabled>
                <option value="1">1ª série</option>
                <option value="2">2ª série</option>
                <option value="3">3ª série</option>
            </select>

            <div class="lt-passo"><span class="lt-n">3</span>Semestre</div>
            <select class="form-select mb-3" id="selSemestre" disabled>
                <option value="both">1º e 2º semestres</option>
                <option value="1">1º semestre</option>
                <option value="2">2º semestre</option>
            </select>

            <div class="lt-passo"><span class="lt-n">4</span>Nome do curso</div>
            <input class="form-control mb-3" type="text" id="inpCurso" placeholder="Preenchido ao ler o PDF" disabled>

            <button class="btn btn-primary w-100" type="button" id="btLer" disabled>
                <i class="bi bi-file-earmark-text me-1"></i>Ler o PDF
            </button>
        </form>
    </div>

    <div class="col-lg-8">
        <div class="lt-card" id="areaResultado">
            <div class="text-center py-4" id="vazio">
                <i class="bi bi-filetype-pdf lt-icone-grande"></i>
                <h2 class="h5 mt-2">Nenhum PDF lido ainda</h2>
                <p class="lt-obs mb-0">Escolha o arquivo e clique em Ler o PDF. A tabela aparece aqui.</p>
                <p class="lt-erro mt-3 mb-0" id="erroLeitura" hidden></p>
            </div>

            <div id="resultado" hidden>
                <div id="conferencia" class="lt-aviso mb-3 no-print"></div>

                <div class="mb-3">
                    <h2 class="h5 mb-1" id="tituloRes"></h2>
                    <small class="lt-obs" id="subRes"></small>
                </div>

                <h3 class="lt-subtitulo">Carga horária semanal da turma</h3>
                <div class="table-responsive">
                    <table class="table table-sm align-middle">
                        <thead id="cabTabela"></thead>
                        <tbody id="corpoTabela"></tbody>
                        <tfoot id="rodapeTabela"></tfoot>
                    </table>
                </div>

                <section class="lt-lotacao no-print" id="secLotacao">
                    <h3 class="lt-subtitulo">Escolha o professor de cada componente</h3>
                    <div class="table-responsive">
                        <table class="table table-sm align-middle">
                            <thead><tr><th>Componente</th><th class="text-center">Aulas/sem</th><th>Professor(a)</th></tr></thead>
                            <tbody id="corpoLotacao"></tbody>
                        </table>
                    </div>
                    <div class="lt-obs" id="resumoProf"></div>
                </section>

                <div class="d-flex flex-wrap align-items-center gap-3 mt-3 no-print">
                    <button class="btn btn-success" type="button" id="btSalvar" disabled><i class="bi bi-check2-circle me-1"></i>Salvar lotação</button>
                    <span id="avisoSalvar" class="lt-obs"></span>
                </div>
            </div>
        </div>

        <section class="lt-card mt-4" id="secIndividual" hidden>
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                <h3 class="lt-subtitulo mb-0">Lotação individual dos professores</h3>
                <button class="btn btn-outline-success btn-sm no-print" type="button" id="btImprimir"><i class="bi bi-printer me-1"></i>Imprimir</button>
            </div>
            <p class="lt-obs mb-3">Aulas por semana de cada professor, por série e semestre.</p>
            <div id="individual"></div>
        </section>
    </div>
</div>
<?php
rodape('<script>window.LOT = ' . json_encode($config, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) . ';</script>'
     . '<script type="module" src="assets/js/gerar.js"></script>');
