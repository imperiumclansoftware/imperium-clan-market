import { CodeLanguage, guessLanguage, highlight } from './highlight';

const types = (code: string, lang: CodeLanguage) => highlight(code, lang).filter((t) => t.type !== 'plain').map((t) => `${t.type}:${t.text}`);

describe('highlight', () => {
  it('ne perd ni n’ajoute aucun caractère', () => {
    const samples: [string, CodeLanguage][] = [
      ['{ "id": "imperium.hello", "size": 12, "ok": true }', 'json'],
      ["<?php\n#[Route('/x')]\nfunction a($b) { return 'c'; } // fin", 'php'],
      ["import { X } from 'y';\n@Component({ template: `<p>{{ 'a' | t }}</p>` })", 'ts'],
      ['curl -X POST https://m/api -H "Authorization: Bearer $KEY" # note', 'bash'],
      ['plugin.json\nbackend/', 'text'],
    ];
    for (const [code, lang] of samples) {
      expect(highlight(code, lang).map((t) => t.text).join('')).toBe(code);
    }
  });

  it('distingue propriétés et valeurs en JSON', () => {
    expect(types('{ "name": "Salut", "w": 6, "x": null }', 'json')).toEqual([
      'property:"name"', 'string:"Salut"', 'property:"w"', 'number:6', 'property:"x"', 'keyword:null',
    ]);
  });

  it('reconnaît variables, attributs et commentaires PHP', () => {
    expect(types("#[IsGranted('x')]\n$this->y(); // z", 'php')).toEqual([
      "decorator:#[IsGranted('x')]", 'variable:$this', 'function:y', 'comment:// z',
    ]);
  });

  it('reconnaît mots-clés, chaînes, décorateurs et balises en TypeScript', () => {
    expect(types("export const a = 'b';\n@Input()\n<ng-template uiWidgetFront><p>", 'ts')).toEqual([
      'keyword:export', 'keyword:const', "string:'b'", 'decorator:@Input', 'tag:<ng-template', 'tag:<p>',
    ]);
    // Génériques et flèches ne sont pas des balises.
    expect(types('inject<Config>(() => x)', 'ts').filter((t) => t.startsWith('tag:'))).toEqual([]);
  });

  it('reconnaît commande, options, variables et commentaires shell', () => {
    expect(types('curl -X POST "$URL" # envoi', 'bash')).toEqual(['function:curl', 'keyword:-X', 'string:"$URL"', 'comment:# envoi']);
  });

  it('devine le langage d’après le titre ou le contenu', () => {
    expect(guessLanguage('plugin.json', '{}')).toBe('json');
    expect(guessLanguage('backend/src/X.php', '<?php')).toBe('php');
    expect(guessLanguage('federation.config.mjs', 'export default {}')).toBe('ts');
    expect(guessLanguage(undefined, 'php tools/pack-plugin.php x')).toBe('bash');
    expect(guessLanguage('Archive zip', 'plugin.json\nbackend/')).toBe('text');
  });
});
