import assert from "node:assert/strict";
import { test } from "node:test";

import {
  DELETE_CONFIRMATION_WORD,
  isDeleteConfirmationValid,
} from "../src/lib/delete-confirmation";

test("exposes the expected confirmation word", () => {
  assert.equal(DELETE_CONFIRMATION_WORD, "DELETAR");
});

test("accepts the exact word, including surrounding whitespace", () => {
  assert.equal(isDeleteConfirmationValid("DELETAR"), true);
  assert.equal(isDeleteConfirmationValid("  DELETAR  "), true);
  assert.equal(isDeleteConfirmationValid("\tDELETAR\n"), true);
});

test("rejects empty or whitespace-only values", () => {
  assert.equal(isDeleteConfirmationValid(""), false);
  assert.equal(isDeleteConfirmationValid("   "), false);
});

test("is case-sensitive and rejects mixed or lower case", () => {
  assert.equal(isDeleteConfirmationValid("deletar"), false);
  assert.equal(isDeleteConfirmationValid("Deletar"), false);
  assert.equal(isDeleteConfirmationValid("dElEtAr"), false);
});

test("rejects partial words, internal spaces and unrelated text", () => {
  assert.equal(isDeleteConfirmationValid("DELET"), false);
  assert.equal(isDeleteConfirmationValid("DELETA"), false);
  assert.equal(isDeleteConfirmationValid("DELETAR!"), false);
  assert.equal(isDeleteConfirmationValid("DE LETAR"), false);
  assert.equal(isDeleteConfirmationValid("DELETAR DELETAR"), false);
  assert.equal(isDeleteConfirmationValid("excluir"), false);
  assert.equal(isDeleteConfirmationValid("DELETAR\nDELETAR"), false);
});
