/* Início, Professores e Lotações geradas. */
import { $, el, lerProfs, gravarProfs, lerLots, gravarLots, dataCurta } from './sistema.js';

/* ---------- Início ---------- */
if ($('saudacao')) {
    const h = new Date().getHours();
    const sauda = h < 12 ? 'Bom dia' : h < 18 ? 'Boa tarde' : 'Boa noite';
    $('saudacao').textContent = sauda + '! Bem-vindo(a) à lotação dos professores.';
    const nProf = lerProfs().length, nLot = lerLots().length;
    $('contaProfs').textContent = nProf ? nProf + ' professor(es) cadastrado(s).' : 'Cadastre os professores para escolher na lotação.';
    $('contaLots').textContent = nLot ? nLot + ' lotação(ões) salva(s) neste navegador.' : 'Nenhuma lotação salva ainda.';
}

/* ---------- Professores ---------- */
if ($('listaProfs')) {
    const desenhar = () => {
        const lista = lerProfs().sort((a, b) => a.localeCompare(b, 'pt-BR'));
        const ul = $('listaProfs');
        ul.replaceChildren();
        if (!lista.length) ul.append(el('li', { className: 'lt-obs', textContent: 'Nenhum professor cadastrado.' }));
        lista.forEach(nome => {
            const ver = el('button', { type: 'button', className: 'btn btn-link p-0 text-start', textContent: nome });
            ver.addEventListener('click', () => mostrarProfessor(nome));
            const remover = el('button', { type: 'button', className: 'btn btn-sm btn-outline-danger', title: 'Remover', innerHTML: '<i class="bi bi-trash"></i>' });
            remover.addEventListener('click', () => {
                if (!confirm('Remover ' + nome + ' do cadastro? As lotações já salvas não mudam.')) return;
                gravarProfs(lerProfs().filter(n => n !== nome));
                desenhar();
                $('semSelecao').hidden = false;
                $('secVerProf').hidden = true;
            });
            ul.append(el('li', { className: 'd-flex justify-content-between align-items-center gap-2 py-1 border-bottom' }, ver, remover));
        });
    };

    const adicionar = () => {
        const nome = $('novoProf').value.trim().replace(/\s+/g, ' ');
        const erro = $('erroProf');
        if (nome.length < 3) { erro.textContent = 'Digite o nome completo do professor.'; erro.hidden = false; return; }
        const lista = lerProfs();
        if (lista.some(n => n.toLowerCase() === nome.toLowerCase())) { erro.textContent = 'Esse professor já está cadastrado.'; erro.hidden = false; return; }
        lista.push(nome);
        gravarProfs(lista);
        $('novoProf').value = '';
        erro.hidden = true;
        desenhar();
    };
    $('btAddProf').addEventListener('click', adicionar);
    $('novoProf').addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); adicionar(); } });

    const mostrarProfessor = nome => {
        $('semSelecao').hidden = true;
        $('secVerProf').hidden = false;
        $('tituloVerProf').textContent = nome;
        const corpo = $('lotacaoVerProf');
        corpo.replaceChildren();
        const linhas = [];
        lerLots().forEach(lot => {
            const itens = lot.itens.filter(i => i.professor === nome);
            if (itens.length) linhas.push({ lot, itens });
        });
        if (!linhas.length) { corpo.append(el('p', { className: 'lt-obs mb-0', textContent: 'Ainda não aparece em nenhuma lotação salva.' })); return; }
        linhas.forEach(({ lot, itens }) => {
            const tot1 = itens.reduce((t, i) => t + i.a1, 0), tot2 = itens.reduce((t, i) => t + i.a2, 0);
            corpo.append(el('div', { className: 'mb-3' },
                el('div', { className: 'lt-prof-cab' },
                    el('strong', { textContent: lot.curso }),
                    el('small', { className: 'lt-obs', textContent: 'Salva em ' + dataCurta(lot.criado_em) + ' · ' + tot1 + ' aulas/sem (1º) · ' + tot2 + ' (2º)' })),
                el('div', { className: 'table-responsive' }, el('table', { className: 'table table-sm align-middle mb-0' },
                    el('thead', {}, el('tr', {}, el('th', { textContent: 'Turma' }), el('th', { textContent: 'Componente' }),
                        el('th', { className: 'text-center', textContent: 'Aulas/sem · 1º' }), el('th', { className: 'text-center', textContent: 'Aulas/sem · 2º' }))),
                    el('tbody', {}, ...itens.map(i => el('tr', {},
                        el('td', { textContent: i.serie + 'ª série' }), el('td', { textContent: i.componente }),
                        el('td', { className: 'text-center', textContent: i.a1 || '—' }), el('td', { className: 'text-center', textContent: i.a2 || '—' })))))));
        });
    };
    desenhar();
}

/* ---------- Lotações geradas ---------- */
if ($('listaLots')) {
    const id = new URLSearchParams(location.search).get('id');
    const lista = () => lerLots().sort((a, b) => b.criado_em.localeCompare(a.criado_em));

    const desenharLista = () => {
        const todas = lista();
        $('listaVazia').hidden = todas.length > 0;
        $('tabelaLots').hidden = todas.length === 0;
        const corpo = $('corpoLots');
        corpo.replaceChildren();
        todas.forEach(lot => {
            const profs = new Set(lot.itens.map(i => i.professor).filter(Boolean)).size;
            const abrir = el('a', { className: 'btn btn-sm btn-outline-success', href: 'lotacoes.html?id=' + lot.id, textContent: 'Abrir' });
            corpo.append(el('tr', {},
                el('td', {}, el('strong', { textContent: lot.curso }), el('div', { className: 'lt-obs', textContent: lot.fonte || '' })),
                el('td', { textContent: dataCurta(lot.criado_em) }),
                el('td', { className: 'text-center', textContent: lot.itens.length }),
                el('td', { className: 'text-center', textContent: profs }),
                el('td', { className: 'text-end' }, abrir)));
        });
    };

    const desenharDetalhe = lot => {
        $('tituloLot').textContent = lot.curso;
        $('subLot').textContent = 'Salva em ' + dataCurta(lot.criado_em) + (lot.fonte ? ' · ' + lot.fonte : '');
        const grupos = new Map();
        lot.itens.forEach(i => {
            const chave = i.professor || 'Sem professor indicado';
            if (!grupos.has(chave)) grupos.set(chave, []);
            grupos.get(chave).push(i);
        });
        const area = $('porProfLot');
        area.replaceChildren();
        [...grupos.entries()].sort((a, b) => a[0].localeCompare(b[0], 'pt-BR')).forEach(([nome, itens]) => {
            itens.sort((a, b) => a.serie - b.serie || a.componente.localeCompare(b.componente, 'pt-BR'));
            const t1 = itens.reduce((t, i) => t + i.a1, 0), t2 = itens.reduce((t, i) => t + i.a2, 0);
            area.append(el('section', { className: 'lt-card mb-3' },
                el('div', { className: 'lt-prof-cab' }, el('h3', { className: 'lt-subtitulo mb-0', textContent: nome }),
                    el('small', { className: 'lt-obs', textContent: t1 + ' aulas/sem (1º) · ' + t2 + ' (2º)' })),
                el('div', { className: 'table-responsive' }, el('table', { className: 'table table-sm align-middle mb-0' },
                    el('thead', {}, el('tr', {}, el('th', { textContent: 'Turma' }), el('th', { textContent: 'Componente' }),
                        el('th', { className: 'text-center', textContent: 'Aulas/sem · 1º' }), el('th', { className: 'text-center', textContent: 'Aulas/sem · 2º' }))),
                    el('tbody', {}, ...itens.map(i => el('tr', {},
                        el('td', { textContent: i.serie + 'ª série' }), el('td', { textContent: i.componente }),
                        el('td', { className: 'text-center', textContent: i.a1 || '—' }), el('td', { className: 'text-center', textContent: i.a2 || '—' }))))))));
        });
        $('btExcluirLot').onclick = () => {
            if (!confirm('Excluir esta lotação salva neste navegador?')) return;
            gravarLots(lerLots().filter(l => l.id !== lot.id));
            location.href = 'lotacoes.html';
        };
    };

    const lot = id ? lerLots().find(l => l.id === id) : null;
    if (lot) {
        $('listaLots').hidden = true;
        $('detalheLot').hidden = false;
        desenharDetalhe(lot);
    } else {
        desenharLista();
    }
}
