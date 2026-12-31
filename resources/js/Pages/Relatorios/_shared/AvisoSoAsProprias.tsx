// Diz de quem são os números quando a empresa liga "Só as próprias vendas também nos relatórios" (Segurança › Regras).
// Sai também na folha impressa: sem isto, o total de uma pessoa passaria pelo da empresa.
export function AvisoSoAsProprias({ ligado }: { ligado?: boolean }) {
  return ligado
    ? <p data-contract="so-as-proprias" className="text-xs text-muted-foreground">Aqui entram só as suas vendas e as da sua equipe.</p>
    : null;
}
