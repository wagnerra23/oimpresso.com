// Grupo "Veículo": busca por placa, modelo ou cliente; escolhido, vira um cartão com "Trocar".
// Cadastrar veículo abre a gaveta por cima: a OS em preparo não se perde.
import { Link } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useState } from 'react';
import { Inline, Stack } from '@/Components/layout';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import QuickAddVehicleSheet from '@/Pages/Sells/_components/QuickAddVehicleSheet';
import PlacaVeiculo from '../board/PlacaVeiculo';
import { ALTURA, Campo } from './partes';
import type { VeiculoOpcao } from './tipos';

const VISIVEIS = 5;
const limpo = (t: string) => t.normalize('NFD').replace(/[^a-zA-Z0-9]/g, '').toLowerCase();

function Placas({ v }: { v: VeiculoOpcao }) {
  return (
    <Inline gap={1} wrap className="flex-none">
      <PlacaVeiculo placa={v.plate} />
      {v.secondary_plate ? <PlacaVeiculo placa={v.secondary_plate} /> : null}
    </Inline>
  );
}

interface Props {
  veiculos: VeiculoOpcao[];
  valor: string;
  /** Cliente desta OS, quando já se sabe; senão vale o dono do veículo. */
  cliente?: string | null;
  tipos?: Record<string, string>;
  contatoId: number | null;
  erro?: string;
  /** OS que este veículo já tem aberta. */
  osAberta?: number;
  /** null = "Trocar". */
  onEscolher: (v: VeiculoOpcao | null) => void;
}

export default function EscolhaDoVeiculo({ veiculos, valor, cliente, tipos, contatoId, erro, osAberta, onEscolher }: Props) {
  const [novos, setNovos] = useState<VeiculoOpcao[]>([]);
  const [busca, setBusca] = useState('');
  const [cadastrando, setCadastrando] = useState(false);
  const podeCadastrar = !!tipos && Object.keys(tipos).length > 0;
  const todos = [...veiculos, ...novos];
  const escolhido = todos.find((v) => String(v.id) === valor);
  const nome = (v: VeiculoOpcao) => v.nome || tipos?.[v.vehicle_type] || v.vehicle_type;

  const q = limpo(busca);
  const achados = todos.filter((v) => [v.plate, v.secondary_plate, nome(v), v.cliente].some((t) => limpo(t ?? '').includes(q)));
  // O foco segue para o controle que ficou no lugar (os dois têm o id `vehicle_id`).
  const escolher = (v: VeiculoOpcao | null) => {
    onEscolher(v);
    setBusca('');
    requestAnimationFrame(() => document.getElementById('vehicle_id')?.focus());
  };

  return (
    <>
      {escolhido ? (
        <Inline gap={3} data-field="vehicle_id" className="col-span-full rounded-[8px] border border-border bg-card p-3">
          <Placas v={escolhido} />
          <span className="min-w-0 flex-1 break-words">
            <b className="block font-semibold text-foreground">{nome(escolhido)}</b>
            <span className="block text-xs text-muted-foreground">{cliente || escolhido.cliente || 'Sem cliente'}</span>
          </span>
          <Button id="vehicle_id" type="button" variant="outline" size="sm" className="pointer-coarse:min-h-11" aria-label={`Trocar o veículo ${escolhido.plate}`} onClick={() => escolher(null)}>Trocar</Button>
        </Inline>
      ) : (
        <Stack gap={0} className="col-span-full">
          <Campo id="vehicle_id" rotulo="Buscar por placa, modelo ou cliente" cheio erro={erro}>
            <Input
              id="vehicle_id"
              type="search"
              autoFocus
              autoComplete="off"
              className={ALTURA}
              value={busca}
              placeholder="Ex.: MLK-6J40"
              aria-invalid={!!erro}
              onChange={(e) => setBusca(e.target.value)}
              onKeyDown={(e) => {
                if (e.key !== 'Enter' || e.ctrlKey || e.metaKey) return;
                // Enter na busca escolhe; não envia a OS pela metade.
                e.preventDefault();
                if (q && achados[0]) escolher(achados[0]);
              }}
            />
          </Campo>
          {achados.length > 0 ? (
            <ul aria-label="Veículos encontrados" className="my-2.5 w-full rounded-[8px] border border-border bg-card">
              {achados.slice(0, VISIVEIS).map((v) => (
                <li key={v.id} className="border-b border-border/60 last:border-b-0">
                  <Inline asChild gap={3} className="w-full px-3 py-[9px] text-left text-[12.5px] hover:bg-muted pointer-coarse:min-h-11">
                    <button type="button" onClick={() => escolher(v)}>
                      <Placas v={v} />
                      <span className="min-w-0 break-words">
                        <b className="block font-semibold text-foreground">{nome(v)}</b>
                        <span className="block text-xs text-muted-foreground">{v.cliente ?? 'Sem cliente'}</span>
                      </span>
                    </button>
                  </Inline>
                </li>
              ))}
            </ul>
          ) : (
            <p className="my-2.5 text-muted-foreground">{todos.length === 0 ? 'Nenhum veículo cadastrado.' : 'Nenhum veículo com essa busca.'}</p>
          )}
          {achados.length > VISIVEIS ? <p className="mb-2.5 text-xs text-muted-foreground">Mais {achados.length - VISIVEIS}. Continue digitando para achar.</p> : null}
          {podeCadastrar ? (
            <Button type="button" variant="outline" size="sm" className="self-start pointer-coarse:min-h-11" data-testid="os-cadastrar-veiculo" onClick={() => setCadastrando(true)}>
              <Plus aria-hidden /> Cadastrar veículo novo
            </Button>
          ) : (
            <Button asChild variant="outline" size="sm" className="self-start"><Link href="/oficina-auto/veiculos/create"><Plus aria-hidden /> Cadastrar veículo novo</Link></Button>
          )}
        </Stack>
      )}
      {escolhido && osAberta ? (
        <p className="col-span-full text-xs text-warning-fg">
          Este veículo já tem a OS #{osAberta} aberta.{' '}
          <Link href={`/oficina-auto/ordens-servico/${osAberta}`} className="text-primary underline underline-offset-[3px]">Ver OS #{osAberta}</Link>
        </p>
      ) : null}
      {podeCadastrar ? (
        <QuickAddVehicleSheet
          open={cadastrando}
          onClose={() => setCadastrando(false)}
          contactId={contatoId}
          vehicleTypes={tipos}
          prefillPlate={busca.trim().toUpperCase()}
          onCreated={(v) => {
            const novo: VeiculoOpcao = {
              id: v.id, plate: v.plate, secondary_plate: v.secondary_plate ?? null, vehicle_type: String(v.vehicle_type ?? ''), contact_id: contatoId, cliente,
            };
            setNovos((lista) => [...lista, novo]);
            escolher(novo);
          }}
        />
      ) : null}
    </>
  );
}
