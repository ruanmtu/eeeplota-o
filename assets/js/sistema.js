/* Funções comuns: professores e lotações salvos neste navegador. */
export const PROFS_KEY = 'lotacao.professores';
export const LOTS_KEY = 'lotacao.salvas';

export const lerProfs = () => JSON.parse(localStorage.getItem(PROFS_KEY) || '[]');
export const gravarProfs = lista => localStorage.setItem(PROFS_KEY, JSON.stringify(lista));
export const lerLots = () => JSON.parse(localStorage.getItem(LOTS_KEY) || '[]');
export const gravarLots = lista => localStorage.setItem(LOTS_KEY, JSON.stringify(lista));

export const $ = id => document.getElementById(id);

export function el(tag, props = {}, ...filhos) {
    const n = document.createElement(tag);
    Object.assign(n, props);
    filhos.forEach(f => n.append(f));
    return n;
}

export const dataCurta = iso => new Date(iso).toLocaleString('pt-BR', { dateStyle: 'short', timeStyle: 'short' });
