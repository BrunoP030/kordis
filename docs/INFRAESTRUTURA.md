# Kordis — Infraestrutura de produção (AWS)

Este documento descreve como o Kordis está hospedado hoje: o servidor, o que roda nele, como as requisições chegam, como o sistema é atualizado, monitorado, protegido e como os backups são feitos.

> Endereço atual: **http://3.228.42.59** (sem domínio e sem HTTPS por enquanto).

---

## 1. Visão geral

Todo o Kordis roda em **um único servidor** na AWS (Amazon EC2). Frontend, backend, banco de dados e o servidor de tempo real ficam na mesma máquina, atrás do Nginx, então o navegador acessa um só endereço.

```
                       Internet (porta 80)
                              │
                         ┌────▼────┐
                         │  Nginx  │
                         └────┬────┘
        ┌─────────────────────┼───────────────────────┐
        │ /                   │ /api, /sanctum, /up   │ /app (WebSocket)
        ▼                     ▼                       ▼
 frontend/dist          PHP-FPM 8.5              Reverb :8080
 (Vue compilado)        (Laravel 12)             (tempo real)
                              │                       ▲
                              ▼                       │ eventos
                        PostgreSQL 18 ◄───────────────┘ (Laravel → Reverb)
```

Ao lado da aplicação rodam serviços de apoio: agente do **CloudWatch** (logs e métricas), **fail2ban** (proteção do SSH), **atualizações automáticas de segurança** e o **backup diário** do banco.

---

## 2. Servidor

| Item | Valor |
|---|---|
| Provedor | AWS — conta no Free plan (créditos) |
| Região | us-east-1 (Norte da Virgínia) |
| Serviço | Amazon EC2 |
| Tipo de instância | t3.micro (2 vCPU, 1 GB de RAM) |
| Sistema operacional | Ubuntu Server 26.04 LTS |
| Disco | 20 GB (EBS gp3) |
| Swap | 2 GB em `/swapfile` (necessário por causa da pouca RAM) |
| IP | Elastic IP fixo `3.228.42.59` |
| Acesso administrativo | SSH com chave `.pem` (usuário `ubuntu`) |

### Software instalado

| Componente | Versão | Função |
|---|---|---|
| Nginx | 1.28 | Servidor web e proxy reverso |
| PHP-FPM | 8.5 | Executa o Laravel (`/run/php/php8.5-fpm.sock`) |
| PostgreSQL | 18 | Banco de dados `kordis_db` (usuário `kordis`) |
| Composer | 2.x | Dependências PHP |
| Node.js | 22 | Só para compilar o frontend (não fica servindo nada) |
| Supervisor | — | Mantém o Reverb rodando |
| Amazon CloudWatch Agent | — | Envia logs e métricas para a AWS |
| fail2ban | — | Bloqueia IPs que erram o SSH repetidamente |
| unattended-upgrades | — | Instala atualizações de segurança do Ubuntu sozinho |

---

## 3. Como as requisições chegam (Nginx)

Configuração em `/etc/nginx/sites-available/kordis` (site padrão do Nginx removido).

| Caminho | Destino | Observação |
|---|---|---|
| `/` e demais rotas | `/var/www/kordis/frontend/dist` | SPA do Vue; rotas desconhecidas caem em `index.html` |
| `/api/*`, `/sanctum/*`, `/up` | Laravel via PHP-FPM | Inclui `/api/broadcasting/auth` (autorização dos canais) |
| `/app` | Reverb em `127.0.0.1:8080` | WebSocket (upgrade de conexão), timeout de 1 h |

Como frontend e API estão no **mesmo endereço**, a autenticação do Sanctum por cookie funciona sem configuração de CORS entre domínios.

O Reverb escuta **apenas em 127.0.0.1**, então a porta 8080 não fica exposta à internet. O navegador conecta pela porta 80 (`/app`) e o Nginx repassa.

---

## 4. Processos que ficam rodando

| Processo | Gerenciado por | Sobe sozinho após reiniciar? |
|---|---|---|
| nginx | systemd | Sim |
| php8.5-fpm | systemd | Sim |
| postgresql | systemd | Sim |
| kordis-reverb (`php artisan reverb:start --host=127.0.0.1 --port=8080`, usuário `www-data`) | Supervisor (`/etc/supervisor/conf.d/kordis-reverb.conf`) | Sim |
| amazon-cloudwatch-agent | systemd | Sim |
| fail2ban | systemd | Sim |
| cron (backup diário) | systemd | Sim |

Não há *queue worker*: os eventos de tempo real usam `ShouldBroadcastNow` e são enviados na hora, sem fila.

Se a instância for interrompida e iniciada de novo, tudo volta sozinho em 1–2 minutos, e o IP continua o mesmo (Elastic IP).

---

## 5. Pastas e arquivos importantes

| Caminho | Conteúdo |
|---|---|
| `/var/www/kordis` | Clone do repositório (GitHub, branch `main`) |
| `/var/www/kordis/backend/.env` | Configuração de produção do Laravel (**não versionado**) |
| `/var/www/kordis/frontend/.env` | Variáveis de build do Vue (**não versionado**) |
| `/var/www/kordis/frontend/dist` | Frontend compilado, servido pelo Nginx |
| `/var/www/kordis/backend/storage/logs/laravel-AAAA-MM-DD.log` | Log do Laravel, um arquivo por dia (mantém 14) |
| `/var/www/kordis/backend/storage/logs/auditoria-AAAA-MM-DD.log` | Log de auditoria em JSON, um arquivo por dia (mantém 90) |
| `/var/log/nginx/error.log` | Erros do Nginx |
| `/var/log/kordis-reverb.log` | Saída do Reverb |
| `/etc/nginx/sites-available/kordis` | Configuração do site |
| `/etc/supervisor/conf.d/kordis-reverb.conf` | Configuração do Reverb no Supervisor |
| `/opt/aws/amazon-cloudwatch-agent/etc/kordis.json` | O que o agente do CloudWatch coleta |
| `/usr/local/bin/kordis-backup.sh` | Script de backup do banco |
| `/etc/cron.d/kordis-backup` | Agendamento do backup |
| `/var/backups/kordis` | Backups do banco (só o root lê) |
| `/home/ubuntu/atualizar.sh` | Script de atualização (deploy) |

**Permissões:** `storage/` e `bootstrap/cache/` usam ACL (`setfacl`) para que tanto `www-data` (PHP-FPM/Reverb) quanto `ubuntu` (quem roda o `artisan`) possam escrever, inclusive em arquivos criados depois.

---

## 6. Configuração de produção (`.env`)

Valores sensíveis ficam só no servidor. Principais diferenças em relação ao ambiente local:

**Backend**

| Variável | Valor em produção |
|---|---|
| `APP_ENV` / `APP_DEBUG` | `production` / `false` |
| `APP_URL`, `FRONTEND_URL` | `http://3.228.42.59` |
| `SANCTUM_STATEFUL_DOMAINS` | `3.228.42.59` |
| `DB_*` | PostgreSQL local, banco `kordis_db`, usuário `kordis` |
| `BROADCAST_CONNECTION` | `reverb` |
| `REVERB_HOST` / `REVERB_PORT` / `REVERB_SCHEME` | `127.0.0.1` / `8080` / `http` (o Laravel fala direto com o Reverb) |
| `LOG_STACK` / `LOG_LEVEL` | `daily` / `error` |
| `AUDITORIA_DESTINO` | `arquivo` (é o padrão; não precisa constar no `.env`) |
| `SAIR_AI_*`, `ANTHROPIC_API_KEY` | Configuração da S.A.I.R.; sem chave, usa as regras locais (sem custo) |

**Frontend**

| Variável | Valor em produção |
|---|---|
| `VITE_REVERB_APP_KEY` | Igual a `REVERB_APP_KEY` do backend |
| `VITE_REVERB_HOST` / `PORT` / `SCHEME` | `3.228.42.59` / `80` / `http` (passa pelo Nginx) |
| `VITE_SYNCFUSION_LICENSE_KEY` | Licença da Syncfusion |

As variáveis `VITE_*` são embutidas no build: se mudarem, é preciso compilar o frontend de novo.

---

## 7. Atualização (deploy)

O código sobe para o GitHub e o servidor puxa. Não há deploy automático.

```bash
ssh -i kordis-key.pem ubuntu@3.228.42.59
~/atualizar.sh
```

O script `~/atualizar.sh` executa, parando no primeiro erro:

1. `git pull` em `/var/www/kordis`
2. `composer install --no-dev -o --no-interaction`
3. `php artisan migrate --force`
4. `php artisan optimize` (cache de config, rotas e views)
5. `npm ci` e `NODE_OPTIONS=--max-old-space-size=2048 npm run build`. Sem o ajuste de memória, o build estoura a RAM de 1 GB.
6. `sudo supervisorctl restart kordis-reverb`

Depois, recarregar o navegador com **Ctrl+F5**.

**Quando houver permissões novas** no `RolesAndPermissionsSeeder`, rodar também:

```bash
cd /var/www/kordis/backend && php artisan db:seed --class=RolesAndPermissionsSeeder --force && php artisan optimize
```

⚠️ **Nunca rodar `php artisan db:seed` completo em produção:** ele recria os usuários de demonstração com a senha padrão.

---

## 8. Segurança

| Camada | O que está configurado |
|---|---|
| Firewall (Security Group) | Entrada liberada só nas portas **22** (SSH, restrita ao IP do administrador), **80** e **443** |
| SSH | Somente com chave `.pem`; login por senha desativado (`passwordauthentication no`) |
| fail2ban | Bloqueia por 10 minutos o IP que errar o SSH 5 vezes |
| Atualizações | `unattended-upgrades` instala as correções de segurança do Ubuntu automaticamente |
| Reverb | Escuta só em `127.0.0.1`; a porta 8080 não fica exposta |
| Laravel | `APP_DEBUG=false` (não mostra detalhes de erro ao usuário) |
| Segredos | `.env` fora do Git; chaves de IA e de licença só no servidor |
| Permissões AWS | A instância usa a função IAM `kordis-cloudwatch` (só permissão de enviar logs/métricas), sem chaves de acesso gravadas no servidor |

**LGPD:** o `access.log` do Nginx **não** é enviado ao CloudWatch, porque a busca de pacientes vai na URL. Logs de erro do Laravel podem conter dados do banco e ficam armazenados nos EUA (us-east-1), o que conta como transferência internacional de dados. O acesso à conta AWS deve ser restrito.

**Auditoria:** cada visualização ou alteração de paciente, prontuário e usuário, e cada login (inclusive senha errada e bloqueio), fica registrada no arquivo `auditoria-*.log` e é enviada ao CloudWatch, fora do servidor (`AUDITORIA_DESTINO=arquivo`). Se for preciso consultar pelo sistema, dá para gravar também na tabela `auditoria` (`banco` ou `ambos`), que só aceita inserção.

---

## 9. Monitoramento (Amazon CloudWatch)

O agente do CloudWatch roda no servidor e envia:

**Logs**

| Grupo de logs | Origem | Retenção |
|---|---|---|
| `/kordis/laravel` | `backend/storage/logs/laravel*.log` (erros da aplicação; entradas de várias linhas são agrupadas) | 30 dias |
| `/kordis/nginx-erros` | `/var/log/nginx/error.log` | 30 dias |
| `/kordis/auditoria` | `backend/storage/logs/auditoria*.log` (quem visualizou ou alterou pacientes, prontuários e usuários; logins) | 365 dias |

Em produção a auditoria usa `AUDITORIA_DESTINO=arquivo`: os registros **não** vão para o banco, só para o arquivo e daí para o CloudWatch, que é o registro oficial (fora do servidor, 365 dias). Para consultar: **CloudWatch → Logs Insights**, grupo `/kordis/auditoria`, por exemplo:

```
fields @timestamp, @message
| filter @message like /"paciente_id":45/
| sort @timestamp desc
``` Detalhes do que é auditado na seção "Auditoria (LGPD)" do README.

**Métricas** (namespace `CWAgent`): uso de memória (`mem_used_percent`) e uso de disco da raiz (`disk_used_percent`).

**Alarmes** (avisam por e-mail via tópico SNS `kordis-alertas`)

| Alarme | Condição |
|---|---|
| `kordis-memoria-alta` | Memória acima de 90% por 5 minutos |
| `kordis-disco-cheio` | Disco acima de 80% por 5 minutos |

Para consultar os logs: **CloudWatch → Logs → Grupos de logs**, na região Norte da Virgínia.

---

## 10. Backup do banco

| Item | Valor |
|---|---|
| Ferramenta | `pg_dump` do banco `kordis_db`, compactado com `gzip` |
| Script | `/usr/local/bin/kordis-backup.sh` |
| Frequência | Todo dia às 03:00 UTC (00:00 em Brasília), via `/etc/cron.d/kordis-backup` |
| Destino | `/var/backups/kordis/kordis-AAAA-MM-DD_HHMM.sql.gz` (pasta e arquivos só do root) |
| Retenção | Cerca de 7 dias; os mais antigos são apagados automaticamente |
| Registro | Cada execução grava `backup ok` no log do sistema (`journalctl -t kordis-backup`) |

Tamanho de referência (dez/2026): banco com ~10 MB, backup compactado com 1–2 MB.

**Restaurar** um backup:

```bash
gunzip -c /var/backups/kordis/kordis-AAAA-MM-DD_HHMM.sql.gz | sudo -u postgres psql kordis_db
```

**Limitação:** os backups ficam no mesmo disco do servidor. Protegem contra erro no banco, mas não contra a perda da instância. Recomenda-se baixar uma cópia periodicamente (via `scp`) ou enviar para o Amazon S3.

---

## 11. Custos

A conta está no **Free plan** da AWS: os créditos valem por até 6 meses. Consumo estimado: ~US$ 13/mês (instância ~US$ 7,50, disco ~US$ 1,60, IPv4 público ~US$ 3,60, mais centavos de CloudWatch).

Há um orçamento no **AWS Budgets** que avisa por e-mail qualquer gasto.

⚠️ Quando os créditos ou o prazo acabarem, a AWS **fecha a conta** se ela não for migrada para o plano pago, e o servidor e os backups são perdidos junto. Antes disso, é preciso migrar para o plano pago ou baixar o backup e encerrar.

---

## 12. Limitações e próximos passos

- **Sem HTTPS e sem domínio:** o acesso é por IP via HTTP. Próximo passo: registrar um domínio (Registro.br ou Route 53) e emitir certificado gratuito com Certbot (Let's Encrypt). Ao migrar, atualizar `APP_URL`, `FRONTEND_URL`, `SANCTUM_STATEFUL_DOMAINS` e as variáveis `VITE_REVERB_*` (porta 443, `https`) e recompilar o frontend.
- **Servidor único:** não há redundância. Se a instância cair, o sistema fica fora do ar até ela voltar.
- **Backups só no próprio servidor:** falta cópia externa (S3).
- **Deploy manual:** não há pipeline de CI/CD.
- **Senhas de demonstração:** os usuários criados pelo seeder devem ter as senhas trocadas.

---

## 13. Comandos úteis (no servidor)

```bash
# Status dos serviços
sudo systemctl status nginx php8.5-fpm postgresql --no-pager
sudo supervisorctl status

# Últimos erros
tail -50 /var/www/kordis/backend/storage/logs/laravel-$(date +%F).log
sudo tail -20 /var/log/nginx/error.log
tail -50 /var/log/kordis-reverb.log

# Memória, swap e disco
free -h
df -h /

# Agente do CloudWatch
sudo /opt/aws/amazon-cloudwatch-agent/bin/amazon-cloudwatch-agent-ctl -m ec2 -a status

# fail2ban
sudo fail2ban-client status sshd

# Backups
sudo ls -lh /var/backups/kordis
journalctl -t kordis-backup --since "7 days ago"
```
