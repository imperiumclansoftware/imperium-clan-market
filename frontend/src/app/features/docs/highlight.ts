/**
 * Coloration syntaxique légère pour la documentation : découpe le code en jetons (texte brut + type), rendus par
 * Angular en <span> (interpolation : jamais d'innerHTML, compatible CSP + Trusted Types). Volontairement simple :
 * commentaires, chaînes, mots-clés, nombres, propriétés, variables, décorateurs, balises.
 */
export type CodeLanguage = 'json' | 'ts' | 'php' | 'bash' | 'text';

export type TokenType = 'plain' | 'comment' | 'string' | 'keyword' | 'number' | 'property' | 'variable' | 'decorator' | 'tag' | 'function';

export interface Token {
  readonly type: TokenType;
  readonly text: string;
}

interface Rule {
  readonly type: TokenType;
  readonly pattern: RegExp;
}

const TS_KEYWORDS = [
  'abstract', 'as', 'async', 'await', 'break', 'case', 'catch', 'class', 'const', 'continue', 'default', 'else', 'enum', 'export',
  'extends', 'false', 'finally', 'for', 'from', 'function', 'if', 'implements', 'import', 'in', 'instanceof', 'interface', 'let', 'new',
  'null', 'of', 'private', 'protected', 'public', 'readonly', 'return', 'static', 'super', 'switch', 'this', 'throw', 'true', 'try',
  'type', 'typeof', 'undefined', 'void', 'while', 'yield',
];
const PHP_KEYWORDS = [
  'abstract', 'array', 'as', 'bool', 'catch', 'class', 'const', 'declare', 'echo', 'else', 'elseif', 'extends', 'false', 'final', 'fn',
  'foreach', 'function', 'if', 'implements', 'int', 'interface', 'match', 'namespace', 'new', 'null', 'private', 'protected', 'public',
  'readonly', 'return', 'self', 'static', 'string', 'throw', 'true', 'try', 'use', 'void',
];

const words = (list: readonly string[]): RegExp => new RegExp(`\\b(?:${list.join('|')})\\b`, 'y');

/** Règles essayées dans l'ordre à chaque position (expressions « sticky ») ; sinon un caractère brut. */
const RULES: Record<Exclude<CodeLanguage, 'text'>, readonly Rule[]> = {
  json: [
    { type: 'property', pattern: /"(?:[^"\\\n]|\\.)*"(?=\s*:)/y },
    { type: 'string', pattern: /"(?:[^"\\\n]|\\.)*"/y },
    { type: 'number', pattern: /-?\b\d+(?:\.\d+)?(?:[eE][+-]?\d+)?\b/y },
    { type: 'keyword', pattern: /\b(?:true|false|null)\b/y },
  ],
  ts: [
    { type: 'comment', pattern: /\/\/[^\n]*|\/\*[\s\S]*?\*\/|<!--[\s\S]*?-->/y },
    { type: 'string', pattern: /'(?:[^'\\\n]|\\.)*'|"(?:[^"\\\n]|\\.)*"/y },
    // Balises HTML / composants Angular (minuscules) : pas les génériques TypeScript (<Config>) ni la flèche =>.
    { type: 'tag', pattern: /<\/?[a-z][\w-]*>?|\/>/y },
    { type: 'decorator', pattern: /@[A-Za-z]\w*/y },
    { type: 'keyword', pattern: words(TS_KEYWORDS) },
    { type: 'number', pattern: /\b\d+(?:\.\d+)?\b/y },
    { type: 'function', pattern: /\b[A-Za-z_$][\w$]*(?=\s*\()/y },
    { type: 'property', pattern: /\b[A-Za-z_$][\w$]*(?=\s*:(?!:))/y },
  ],
  php: [
    { type: 'comment', pattern: /\/\/[^\n]*|#(?!\[)[^\n]*|\/\*[\s\S]*?\*\//y },
    { type: 'tag', pattern: /<\?php|\?>/y },
    { type: 'decorator', pattern: /#\[[^\]\n]*\]/y },
    { type: 'string', pattern: /'(?:[^'\\]|\\.)*'|"(?:[^"\\]|\\.)*"/y },
    { type: 'variable', pattern: /\$[A-Za-z_]\w*/y },
    { type: 'keyword', pattern: words(PHP_KEYWORDS) },
    { type: 'number', pattern: /\b\d+(?:\.\d+)?\b/y },
    { type: 'function', pattern: /\b[A-Za-z_]\w*(?=\s*\()/y },
  ],
  bash: [
    { type: 'comment', pattern: /(?<=^|\s)#[^\n]*/y },
    { type: 'string', pattern: /'[^'\n]*'|"(?:[^"\\\n]|\\.)*"/y },
    { type: 'variable', pattern: /\$\{?[A-Za-z_]\w*\}?/y },
    { type: 'keyword', pattern: /(?<=\s|^)--?[A-Za-z][\w-]*/y },
    { type: 'function', pattern: /(?<=^|\n|&&\s|\|\s)\s*[A-Za-z_./][\w./-]*/y },
  ],
};

export function highlight(code: string, language: CodeLanguage): Token[] {
  if (language === 'text') {
    return [{ type: 'plain', text: code }];
  }
  const rules = RULES[language];
  const tokens: Token[] = [];
  let plain = '';
  let index = 0;
  const flush = (): void => {
    if (plain !== '') {
      tokens.push({ type: 'plain', text: plain });
      plain = '';
    }
  };
  while (index < code.length) {
    let matched = false;
    for (const rule of rules) {
      rule.pattern.lastIndex = index;
      const match = rule.pattern.exec(code);
      if (match && match[0] !== '') {
        flush();
        tokens.push({ type: rule.type, text: match[0] });
        index += match[0].length;
        matched = true;
        break;
      }
    }
    if (!matched) {
      // Mot entier sans règle : avancer d'un coup (sinon une règle pourrait reconnaître la fin d'un mot).
      const word = /[A-Za-z0-9_$]+|./ys;
      word.lastIndex = index;
      const piece = word.exec(code)?.[0] ?? code[index];
      plain += piece;
      index += piece.length;
    }
  }
  flush();
  return tokens;
}

/** Langage d'un bloc d'après son titre, quand il n'est pas indiqué. */
export function guessLanguage(title: string | undefined, code: string): CodeLanguage {
  const t = (title ?? '').toLowerCase();
  if (/\.json\b/.test(t) || /^\s*[{[]/.test(code)) return 'json';
  if (/\.php\b/.test(t) || code.includes('<?php') || /\$this->|#\[/.test(code)) return 'php';
  if (/\.(m?js|ts)\b/.test(t) || /\b(import|export|const|@Component)\b/.test(code)) return 'ts';
  if (/^\s*(php|curl|npx|node|cd|bin\/|tools\/|[A-Z_]+=)/m.test(code)) return 'bash';
  return 'text';
}
