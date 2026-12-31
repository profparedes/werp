import assert from "node:assert/strict";
import { test } from "node:test";

import type { SupportedLocale } from "../src/i18n/locale";
import { i18n } from "../src/i18n/config";
import {
  DELETE_CONFIRMATION_WORD,
  DELETE_CONFIRMATION_WORDS,
  getDeleteConfirmationWord,
  isDeleteConfirmationValid,
} from "../src/lib/delete-confirmation";

test("exposes the expected confirmation word per locale", () => {
  assert.equal(DELETE_CONFIRMATION_WORD, "DELETAR");
  assert.deepEqual(DELETE_CONFIRMATION_WORDS, { "pt-BR": "DELETAR", en: "DELETE" });
  assert.equal(getDeleteConfirmationWord(), "DELETAR");
  assert.equal(getDeleteConfirmationWord("pt-BR"), "DELETAR");
  assert.equal(getDeleteConfirmationWord("en"), "DELETE");
  assert.equal(getDeleteConfirmationWord(null), "DELETAR");
  assert.equal(getDeleteConfirmationWord("fr" as SupportedLocale), "DELETAR");
});

test("defaults to pt-BR/DELETAR when the locale is omitted", () => {
  assert.equal(isDeleteConfirmationValid("DELETAR"), true);
  assert.equal(isDeleteConfirmationValid("DELETE"), false);
  assert.equal(isDeleteConfirmationValid("DELETE", "pt-BR"), false);
});

test("accepts the exact pt-BR word, including surrounding whitespace", () => {
  assert.equal(isDeleteConfirmationValid("DELETAR", "pt-BR"), true);
  assert.equal(isDeleteConfirmationValid("  DELETAR  ", "pt-BR"), true);
  assert.equal(isDeleteConfirmationValid("\tDELETAR\n", "pt-BR"), true);
});

test("accepts the exact English word, including surrounding whitespace", () => {
  assert.equal(isDeleteConfirmationValid("DELETE", "en"), true);
  assert.equal(isDeleteConfirmationValid("  DELETE  ", "en"), true);
  assert.equal(isDeleteConfirmationValid("\tDELETE\n", "en"), true);
  assert.equal(isDeleteConfirmationValid("DELETAR", "en"), false);
  assert.equal(isDeleteConfirmationValid("DELETAR", "pt-BR"), true);
});

test("rejects empty or whitespace-only values in both locales", () => {
  for (const locale of ["pt-BR", "en"] as const) {
    assert.equal(isDeleteConfirmationValid("", locale), false);
    assert.equal(isDeleteConfirmationValid("   ", locale), false);
    assert.equal(isDeleteConfirmationValid("\t\n", locale), false);
  }
});

test("is case-sensitive in both locales", () => {
  assert.equal(isDeleteConfirmationValid("deletar", "pt-BR"), false);
  assert.equal(isDeleteConfirmationValid("Deletar", "pt-BR"), false);
  assert.equal(isDeleteConfirmationValid("dElEtAr", "pt-BR"), false);
  assert.equal(isDeleteConfirmationValid("delete", "en"), false);
  assert.equal(isDeleteConfirmationValid("Delete", "en"), false);
  assert.equal(isDeleteConfirmationValid("dElEtE", "en"), false);
});

test("rejects partial words, internal spaces and unrelated text", () => {
  assert.equal(isDeleteConfirmationValid("DELET", "pt-BR"), false);
  assert.equal(isDeleteConfirmationValid("DELETA", "pt-BR"), false);
  assert.equal(isDeleteConfirmationValid("DELETAR!", "pt-BR"), false);
  assert.equal(isDeleteConfirmationValid("DE LETAR", "pt-BR"), false);
  assert.equal(isDeleteConfirmationValid("DELETAR DELETAR", "pt-BR"), false);
  assert.equal(isDeleteConfirmationValid("excluir", "pt-BR"), false);
  assert.equal(isDeleteConfirmationValid("DELETAR\nDELETAR", "pt-BR"), false);

  assert.equal(isDeleteConfirmationValid("DELET", "en"), false);
  assert.equal(isDeleteConfirmationValid("DELE", "en"), false);
  assert.equal(isDeleteConfirmationValid("DELETE!", "en"), false);
  assert.equal(isDeleteConfirmationValid("DE LETE", "en"), false);
  assert.equal(isDeleteConfirmationValid("DELETE DELETE", "en"), false);
  assert.equal(isDeleteConfirmationValid("excluir", "en"), false);
  assert.equal(isDeleteConfirmationValid("DELETE\nDELETE", "en"), false);
});

test("localized instruction and feedback interpolate the active locale word", async () => {
  try {
    await i18n.changeLanguage("en");
    assert.equal(
      i18n.t("modules.typeToConfirm.instruction", { word: "DELETE" }),
      "Type <strong>DELETE</strong> to enable deletion.",
    );
    assert.equal(
      i18n.t("modules.typeToConfirm.invalid", { word: "DELETE" }),
      "Invalid text. Type exactly DELETE, in uppercase.",
    );

    await i18n.changeLanguage("pt-BR");
    assert.equal(
      i18n.t("modules.typeToConfirm.instruction", { word: "DELETAR" }),
      "Digite <strong>DELETAR</strong> para habilitar a exclusão.",
    );
    assert.equal(
      i18n.t("modules.typeToConfirm.invalid", { word: "DELETAR" }),
      "Texto inválido. Digite exatamente DELETAR, em maiúsculas.",
    );
  } finally {
    await i18n.changeLanguage("pt-BR");
  }
});
