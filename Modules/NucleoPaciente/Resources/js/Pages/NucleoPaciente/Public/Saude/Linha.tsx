// @memcofre
//   tela: /paciente/{token}/saude/linha
//   module: NucleoPaciente
//   stories: US-ASSOC-043 (Linha do tempo · UC-AMB-47)
//   permissao: pública (sem login) — link + PIN + teleatendimento, business assinado no token
//
// Linha do tempo: só o que é da própria pessoa — diário, crises, documentos e consultas — do mais
// recente para o mais antigo. Nada de interpretação.
import { Stack } from '@/Components/layout';
import { MolduraSaude } from './_components/MolduraSaude';
import { dataCurta } from './_components/saude';

interface Item { data: string; tipo: 'diario' | 'crise' | 'documento' | 'consulta'; titulo: string; detalhe: string | null }

interface Props {
  token: string;
  itens: Item[];
}

export default function Linha({ token, itens }: Props) {
  return (
    <MolduraSaude titulo="Linha do tempo" token={token}>
      {itens.length === 0 ? (
        <p className="text-base text-muted-foreground">Ainda não há nada registrado.</p>
      ) : (
        <Stack asChild gap={3}>
          <ol data-testid="linha-do-tempo">
            {itens.map((i, k) => (
              <li key={k} className="rounded-md border p-3">
                <Stack gap={1}>
                  <span className="text-base text-muted-foreground">{dataCurta(i.data)}</span>
                  <span className="text-base font-semibold">{i.titulo}</span>
                  {i.detalhe && <span className="text-base">{i.detalhe}</span>}
                </Stack>
              </li>
            ))}
          </ol>
        </Stack>
      )}
    </MolduraSaude>
  );
}
