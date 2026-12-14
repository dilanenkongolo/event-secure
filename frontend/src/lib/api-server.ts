import { API_INTERNAL_URL, API_PREFIX } from "@/lib/config";

/**
 * Lecture des données publiques depuis un composant serveur.
 * Aucune session n'est transmise : ces routes sont accessibles aux visiteurs.
 * Renvoie null sur 404, lève une erreur sur toute autre réponse non-OK.
 */
export async function fetchPublic<T>(path: string): Promise<T | null> {
  const response = await fetch(`${API_INTERNAL_URL}${API_PREFIX}${path}`, {
    headers: { Accept: "application/json" },
  });

  if (response.status === 404) return null;

  if (!response.ok) {
    throw new Error(`API ${response.status} sur ${path}`);
  }

  return (await response.json()) as T;
}
