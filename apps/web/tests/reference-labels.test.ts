import assert from "node:assert/strict";
import { test } from "node:test";

import {
  collectReferenceIds,
  formatReferenceLabel,
  MODULE_FOREIGN_KEYS,
  referenceSearchTerm,
} from "../src/lib/reference-labels";

test("maps operational instead of the removed welders module", () => {
  assert.equal(MODULE_FOREIGN_KEYS.operational, "id");
  assert.equal("welders" in MODULE_FOREIGN_KEYS, false);
});

test("formats operational labels with name, function and registration code", () => {
  assert.equal(
    formatReferenceLabel("operational", {
      id: "op-1",
      name: "João Silva",
      function: "Esmerilhador",
      registration_code: "OP-001",
    }),
    "João Silva (Esmerilhador) · matrícula OP-001",
  );

  assert.equal(
    formatReferenceLabel("operational", {
      id: "op-2",
      name: "Maria Souza",
      function: "Montadora",
      registration_code: null,
    }),
    "Maria Souza (Montadora)",
  );

  assert.equal(
    formatReferenceLabel("operational", {
      id: "op-3",
      name: null,
      function: "Caldeireiro",
      registration_code: "OP-003",
    }),
    "Caldeireiro · matrícula OP-003",
  );

  assert.equal(formatReferenceLabel("operational", { id: "op-4" }), "op-4");
});

test("formats rqs labels with welder identity and code, with fallbacks", () => {
  assert.equal(
    formatReferenceLabel("rqs", {
      id: "rqs-1",
      welder_name: "Carlos Pereira",
      sinete: "S-123",
      code: "RQS-001",
    }),
    "Carlos Pereira (S-123) — RQS-001",
  );

  assert.equal(
    formatReferenceLabel("rqs", {
      id: "rqs-2",
      welder_name: "Ana Lima",
      sinete: null,
      code: "RQS-002",
    }),
    "Ana Lima — RQS-002",
  );

  assert.equal(
    formatReferenceLabel("rqs", {
      id: "rqs-3",
      welder_name: null,
      sinete: "S-999",
      code: "RQS-003",
    }),
    "S-999 — RQS-003",
  );

  assert.equal(
    formatReferenceLabel("rqs", { id: "rqs-4", welder_name: null, sinete: null, code: "RQS-004" }),
    "RQS-004",
  );

  assert.equal(
    formatReferenceLabel("rqs", { id: "rqs-5", welder_name: null, sinete: null }),
    "rqs-5",
  );
});

test("uses API-supported search terms for operational and rqs deep links", () => {
  assert.equal(
    referenceSearchTerm("operational", {
      id: "op-1",
      name: "João Silva",
      function: "Esmerilhador",
      registration_code: "OP-001",
    }),
    "João Silva",
  );

  assert.equal(
    referenceSearchTerm("operational", {
      id: "op-2",
      name: null,
      function: "Montadora",
      registration_code: "OP-002",
    }),
    "OP-002",
  );

  assert.equal(
    referenceSearchTerm("operational", {
      id: "op-3",
      name: null,
      function: "Caldeireiro",
      registration_code: null,
    }),
    "Caldeireiro",
  );

  assert.equal(
    referenceSearchTerm("rqs", {
      id: "rqs-1",
      welder_name: "Carlos Pereira",
      sinete: "S-123",
      code: "RQS-001",
    }),
    "RQS-001",
  );

  assert.equal(
    referenceSearchTerm("rqs", {
      id: "rqs-2",
      welder_name: "Ana Lima",
      sinete: "S-456",
      code: null,
    }),
    "Ana Lima",
  );

  assert.equal(
    referenceSearchTerm("rqs", {
      id: "rqs-3",
      welder_name: null,
      sinete: "S-789",
      code: null,
    }),
    "S-789",
  );
});

test("collects reference ids for operational and rqs columns", () => {
  assert.deepEqual(
    collectReferenceIds(
      [
        { key: "rqs_id", reference_module: "rqs" },
        { key: "operational_id", reference_module: "operational" },
      ],
      [
        { id: "joint-1", rqs_id: "rqs-1", operational_id: "op-1" },
        { id: "joint-2", rqs_id: "rqs-1", operational_id: "op-2" },
      ],
    ),
    { operational: ["op-1", "op-2"], rqs: ["rqs-1"] },
  );
});
