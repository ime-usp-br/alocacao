# Stack legada (somente referencia)

Estes arquivos foram arquivados durante a padronizacao de deploy com Portainer.
Eles **nao fazem parte do contrato** e nao devem ser usados em dev, homologacao
ou producao.

Conteudo:

- `docker-compose.local-mysql.yml`: stack antiga com MySQL, Redis, nginx e bind
  mount de codigo.
- `Dockerfile.local-dev`: Dockerfile antigo de desenvolvimento.
- `entrypoint.local-dev.sh` e `worker-entrypoint.local-dev.sh`: entrypoints antigos.
- `nginx-default.local-dev.conf`: configuracao antiga do nginx.
- `php-local.ini.local-dev`: limites antigos do PHP.

O banco daquela stack era local e pertence ao volume Docker antigo. **Nenhum dado
foi apagado.** Antes de remover qualquer volume, confirme que o banco central do
ambiente esta disponivel, migrado e com backup validado pela infraestrutura.

O deploy atual usa `docker-compose.yml` na raiz, banco externo por dominio e
variaveis configuradas no Portainer.
