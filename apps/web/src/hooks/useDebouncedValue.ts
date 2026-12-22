import { useEffect, useState } from "react";

/**
 * Retorna `value` somente depois de `delay` ms sem alterações.
 *
 * Usado pela busca das listagens para evitar uma requisição por tecla.
 */
export function useDebouncedValue<T>(value: T, delay = 300): T {
  const [debounced, setDebounced] = useState(value);

  useEffect(() => {
    const timeoutId = globalThis.setTimeout(() => setDebounced(value), delay);

    return () => globalThis.clearTimeout(timeoutId);
  }, [value, delay]);

  return debounced;
}
