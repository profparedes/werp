import { useEffect, useState } from "react";

/**
 * Returns `value` only after `delay` ms without changes.
 *
 * Used by listing search to avoid one request per keystroke.
 */
export function useDebouncedValue<T>(value: T, delay = 300): T {
  const [debounced, setDebounced] = useState(value);

  useEffect(() => {
    const timeoutId = globalThis.setTimeout(() => setDebounced(value), delay);

    return () => globalThis.clearTimeout(timeoutId);
  }, [value, delay]);

  return debounced;
}
