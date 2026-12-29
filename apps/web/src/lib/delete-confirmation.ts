/** Exact word the user must type to enable destructive delete actions. */
export const DELETE_CONFIRMATION_WORD = "DELETAR";

/**
 * Returns `true` only when `value` matches the confirmation word after
 * trimming surrounding whitespace (case-sensitive).
 */
export function isDeleteConfirmationValid(value: string): boolean {
  return value.trim() === DELETE_CONFIRMATION_WORD;
}
