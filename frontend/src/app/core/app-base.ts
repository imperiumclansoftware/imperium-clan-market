/**
 * Chemin de base de l'application (<base href>), ex. "/" ou "/proxy/4300/".
 * Permet de servir l'interface et l'API sous un sous-chemin (reverse proxy, aperçu code-server).
 */
export function appBasePath(doc: Document): string {
  const path = new URL(doc.baseURI).pathname;
  return path.endsWith('/') ? path : `${path}/`;
}

/** Préfixe un chemin absolu de l'application ("/api/…") par le chemin de base. Laisse les autres URL intactes. */
export function withAppBase(url: string, doc: Document): string {
  if (!url.startsWith('/') || url.startsWith('//')) {
    return url;
  }
  return appBasePath(doc) + url.slice(1);
}
