import { describe, expect, it } from 'vitest';
import { kbNodeBodyUrl } from '@/Pages/kb/_lib/useKbNodeBody';

describe('kbNodeBodyUrl (UC-KBV2-14)', () => {
  it('mantém a barra do nome como barra e codifica o resto', () => {
    expect(kbNodeBodyUrl('charter:Jana/Painel')).toBe('/kb/nodes/charter%3AJana/Painel');
    expect(kbNodeBodyUrl('0224-claude-4.8-aware')).toBe('/kb/nodes/0224-claude-4.8-aware');
    expect(kbNodeBodyUrl('a?b/c#d')).toBe('/kb/nodes/a%3Fb/c%23d');
  });
});
