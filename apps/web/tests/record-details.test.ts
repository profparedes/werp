import assert from "node:assert/strict";
import { test } from "node:test";
import type { ModuleColumnDefinition } from "@werp/shared-types";

import {
  formatRecordFieldValue,
  RECORD_DETAILS_EMPTY_VALUE,
  recordDisplayTitle,
} from "../src/lib/record-details";

function column(overrides: Partial<ModuleColumnDefinition>): ModuleColumnDefinition {
  return {
    key: "field",
    label: "Campo",
    type: "text",
    required: false,
    hideable: true,
    options: [],
    reference_module: null,
    default_hidden: false,
    ...overrides,
  };
}

test("builds a friendly record title with field and short UUID fallbacks", () => {
  assert.equal(
    recordDisplayTitle("rqs", {
      id: "rqs-1",
      code: "RQS-001",
      welder_name: "Carlos Pereira",
      sinete: "S-123",
    }),
    "Carlos Pereira (S-123) — RQS-001",
  );

  assert.equal(
    recordDisplayTitle("operational", {
      id: "op-1",
      name: "João Silva",
      function: "Esmerilhador",
      registration_code: "OP-001",
    }),
    "João Silva (Esmerilhador) · matrícula OP-001",
  );

  assert.equal(
    recordDisplayTitle("companies", { id: "company-uuid", name: "Solda Forte" }),
    "Solda Forte",
  );
  assert.equal(
    recordDisplayTitle("inspections", { id: "inspection-uuid", code: "INS-001" }),
    "INS-001",
  );
  assert.equal(
    recordDisplayTitle("operational", { id: "12345678-1234-1234-1234-123456789012" }),
    "12345678…",
  );
});

test("formats record values according to catalog column types", () => {
  assert.equal(formatRecordFieldValue(column({ key: "notes" }), null), RECORD_DETAILS_EMPTY_VALUE);
  assert.equal(formatRecordFieldValue(column({ key: "notes" }), ""), RECORD_DETAILS_EMPTY_VALUE);
  assert.equal(
    formatRecordFieldValue(column({ key: "issue_date", type: "date" }), "2026-12-27"),
    "27/12/2026",
  );
  assert.equal(
    formatRecordFieldValue(
      column({
        key: "status",
        type: "select",
        options: [{ value: "active", label: "Ativo" }],
      }),
      "active",
    ),
    "Ativo",
  );
  assert.equal(
    formatRecordFieldValue(
      column({
        key: "status",
        type: "select",
        options: [{ value: "active", label: "Ativo" }],
      }),
      "legacy",
    ),
    "legacy",
  );
  assert.equal(formatRecordFieldValue(column({ key: "active", type: "boolean" }), true), "Sim");
  assert.equal(formatRecordFieldValue(column({ key: "active", type: "boolean" }), false), "Não");
  assert.equal(
    formatRecordFieldValue(column({ key: "notes", type: "textarea" }), "Linha 1\nLinha 2"),
    "Linha 1\nLinha 2",
  );
});

test("resolves reference labels and falls back to the short UUID", () => {
  const referenceColumn = column({ key: "rqs_id", type: "reference", reference_module: "rqs" });
  const resolve = (moduleKey: string, id: string) =>
    moduleKey === "rqs" && id === "rqs-1" ? "Carlos Pereira (S-123) — RQS-001" : undefined;

  assert.equal(
    formatRecordFieldValue(referenceColumn, "rqs-1", resolve),
    "Carlos Pereira (S-123) — RQS-001",
  );
  assert.equal(
    formatRecordFieldValue(referenceColumn, "12345678-1234-1234-1234-123456789012", resolve),
    "12345678…",
  );
});
