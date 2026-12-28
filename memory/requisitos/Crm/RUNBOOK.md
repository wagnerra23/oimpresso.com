# Runbook · CRM

## Problema: Vendedor não recebe notificação de follow-up

**Sintoma**: Follow-up agendado pra 14h, são 15h e ninguém foi avisado.

**Causa possível**: Scheduler não está rodando OU notifications desligadas.

**Correção**:
```bash
# 1. O lembrete está registrado no agendador? Ele NÃO mora no app/Console/Kernel.php:
#    `CrmServiceProvider::registerScheduleCommands()` agenda `pos:sendScheduleNotification`
#    (a cada minuto) e `pos:createRecursiveFollowup` (diário), e só quando APP_ENV=live e o
#    módulo Crm está instalado. Fora disso, nenhum dos dois entra no schedule.
php artisan schedule:list | grep -E "sendScheduleNotification|createRecursiveFollowup"

# 2. Rodar manualmente pra testar (Modules/Crm/Console/SendScheduleNotification.php)
php artisan pos:sendScheduleNotification

# 3. Verificar user tem canal ativo
>>> User::find(1)->notifications
```

## Problema: Lead convertido em Contact some do dashboard

**Sintoma**: Vendedor fecha venda, lead marcado "Won", mas desaparece.

**Causa**: Default filter esconde leads com `life_stage` = "Won" ou "Lost". É feature, não bug.

**Correção**: usar filtro "Incluir ganhos" ou "Incluir perdidos" no topo da lista.

## Problema: Permissão de lead não respeita "view_own"

**Sintoma**: Vendedor A vê leads do vendedor B mesmo sem `view_all`.

**Causa**: Controller não aplicou scope em query.

**Correção**: verificar `CrmLeadController::index` — deve ter:
```php
if (! $user->can('crm.leads.view_all')) {
    $query->where('user_id', $user->id);
}
```

## Comandos úteis

```bash
# Disparar os lembretes de acompanhamento manualmente
php artisan pos:sendScheduleNotification

# Saúde do módulo (Modules/Crm/Console/Commands/CrmHealthCommand.php)
php artisan crm:health
```
