import assert from "node:assert/strict";
import { test } from "node:test";

import { ApiError } from "../src/lib/api";
import {
  BULK_DELETE_PREVIEW_LIMIT,
  bulkDeleteResultSummary,
  bulkDeleteSuccessMessage,
  keepSelectedIds,
  rowSelectionFromIds,
  selectedIdsFromRowSelection,
  summarizeBulkLabels,
} from "../src/lib/bulk-delete";
import { deleteErrorMessage, dependentSummary } from "../src/lib/delete-errors";

test("extracts only selected IDs and projects/keeps a subset of the selection", () => {
  const selection = { a: true, b: false, c: true };
  assert.deepEqual(selectedIdsFromRowSelection(selection), ["a", "c"]);

  assert.deepEqual(keepSelectedIds(selection, ["b", "c"]), { c: true });
  assert.deepEqual(keepSelectedIds(selection, []), {});
  assert.deepEqual(rowSelectionFromIds(["a", "b", "a"]), { a: true, b: true });
  assert.deepEqual(rowSelectionFromIds([]), {});
});

test("formats total success feedback with singular/plural grammar", () => {
  assert.equal(bulkDeleteSuccessMessage(1, "Junta"), "1 registro de junta excluído com sucesso.");
  assert.equal(
    bulkDeleteSuccessMessage(3, "Inspetor"),
    "3 registros de inspetor excluídos com sucesso.",
  );
});

test("summarizes total and partial bulk-delete results", () => {
  assert.equal(
    bulkDeleteResultSummary({ deletedIds: ["a", "b"], failures: [] }),
    "2 excluídos, 0 não puderam ser excluídos.",
  );
  assert.equal(
    bulkDeleteResultSummary({
      deletedIds: ["a"],
      failures: [{ id: "b", error: new Error("409") }],
    }),
    "1 excluído, 1 não pôde ser excluído.",
  );
  assert.equal(
    bulkDeleteResultSummary({
      deletedIds: [],
      failures: [
        { id: "a", error: new Error("409") },
        { id: "b", error: new Error("409") },
      ],
    }),
    "0 excluídos, 2 não puderam ser excluídos.",
  );
});

test("limits the preview labels and reports the remaining count", () => {
  const labels = ["A", "B", "C", "D", "E", "F", "G"];
  const preview = summarizeBulkLabels(labels);

  assert.equal(BULK_DELETE_PREVIEW_LIMIT, 5);
  assert.deepEqual(preview.visible, ["A", "B", "C", "D", "E"]);
  assert.equal(preview.remaining, 2);
  assert.deepEqual(summarizeBulkLabels(["A"]), { visible: ["A"], remaining: 0 });
  assert.deepEqual(summarizeBulkLabels(labels, 0), { visible: [], remaining: 7 });
});

test("extracts friendly dependent labels from 409 conflict errors", () => {
  const conflict = new ApiError(409, "CONFLICT", "Registro em uso.", {
    dependents: {
      inspections: 2,
      joints: 1,
      eps: 3,
      unknown_key: 1,
      ieis: 0,
      invalid: "x",
    },
  });

  assert.deepEqual(dependentSummary(conflict), [
    "2 inspeções",
    "1 junta",
    "3 EPS",
    "1 unknown_key",
  ]);
  assert.deepEqual(dependentSummary(new ApiError(409, "CONFLICT", "Sem detalhes.")), []);
  assert.deepEqual(
    dependentSummary(new ApiError(409, "CONFLICT", "Lista.", { dependents: [] })),
    [],
  );
  assert.deepEqual(dependentSummary(new ApiError(500, "INTERNAL_ERROR", "Erro.")), []);
  assert.deepEqual(dependentSummary(null), []);
});

test("returns readable messages for errors, strings and unknown values", () => {
  assert.equal(deleteErrorMessage(new Error("Registro vinculado.")), "Registro vinculado.");
  assert.equal(deleteErrorMessage("  Falha ao excluir.  "), "Falha ao excluir.");
  assert.equal(
    deleteErrorMessage(new Error("   ")),
    "Não foi possível excluir o registro. Tente novamente.",
  );
  assert.equal(deleteErrorMessage(new Error("   "), "Fallback"), "Fallback");
  assert.equal(deleteErrorMessage(unknownValue(), "Fallback"), "Fallback");
});

function unknownValue(): unknown {
  return { message: "not an Error" };
}
