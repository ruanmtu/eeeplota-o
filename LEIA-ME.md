# Sistema de lotação dos professores

Site estático (HTML, CSS e JavaScript), sem banco de dados e sem login.

- **Início:** saudação e atalhos.
- **Gerar lotação:** lê a matriz curricular em PDF no navegador (o arquivo não é enviado a nenhum servidor), mostra as aulas por semana de cada componente, por série e semestre, e salva a lotação.
- **Professores:** cadastro digitado à mão. Mostra as lotações salvas de cada professor.
- **Lotações geradas:** lista e abre as lotações salvas.

Os professores e as lotações ficam salvos **no navegador** de quem usa (localStorage). Eles não são compartilhados entre computadores.

## Publicação

Actions › Publicar na Hostinger › Run workflow. Segredos: `FTP_SERVIDOR`, `FTP_USUARIO`, `FTP_SENHA`. Variável: `FTP_PASTA` (padrão `/public_html`).
