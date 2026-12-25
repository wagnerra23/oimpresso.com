// O que toda função com IA diz antes do botão: quanto já usou do limite, ou por que está parada. O servidor confere de novo.
import useLimiteDaIa from '@/Hooks/useLimiteDaIa';

export default function AvisoDaIa() {
  const { respostas, franquia, parada } = useLimiteDaIa();
  if (parada) {
    return (
      <p role="status" className="text-sm text-muted-foreground">
        {franquia === null ? 'A sua empresa ainda não tem limite de IA definido, então esta função está parada.' : 'A sua empresa chegou no limite de IA deste mês. A função volta no começo do mês.'}
      </p>
    );
  }
  return <p className="text-xs text-muted-foreground">A IA pode errar: confira antes de usar. Usos no mês: {respostas} de {franquia}.</p>;
}
