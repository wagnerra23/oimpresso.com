// Quem assina o prontuário: o CREFITO é o do cadastro do profissional, nunca o que se digita aqui (UC-FPS-03).
// O campo digitável que havia antes era ignorado pelo servidor. Sem CREFITO, a tela leva ao cadastro.
import { Link } from '@inertiajs/react';

export default function QuemAssina({ crefito, erro }: { crefito: string | null; erro?: string }) {
  return (
    <div className="flex flex-col gap-1 text-sm" data-contract="fisio-quem-assina">
      {crefito
        ? <p>Você assina com <span className="font-mono tabular-nums">{crefito}</span>, do seu cadastro.</p>
        : <p>Falta o seu CREFITO para assinar. <Link href="/fisio/onboarding" className="text-primary underline-offset-4 hover:underline">Cadastrar meu CREFITO</Link></p>}
      {erro && <p className="text-xs text-destructive">{erro}</p>}
    </div>
  );
}
