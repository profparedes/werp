import assert from "node:assert/strict";
import { test } from "node:test";
import type { ModuleColumnDefinition, ModuleKey } from "@werp/shared-types";

import { i18n } from "../src/i18n/config";
import { ApiError } from "../src/lib/api";
import {
  describeTimelineError,
  formatDaysRemaining,
  groupTimelineItems,
  isTimelineBucket,
  TIMELINE_EMPTY_VALUE,
  timelineBucketDescription,
  timelineBucketFilterLabel,
  timelineBucketLabel,
  timelineErrorFallback,
  timelineHorizonLabel,
  timelineItemKey,
  timelineModuleLabel,
  timelineModuleOptions,
  timelineStatusLabel,
  timelineUrgencyVariant,
  type TimelineItem,
} from "../src/lib/timeline";

function item(overrides: Partial<TimelineItem>): TimelineItem {
  return {
    id: "record-1",
    module_key: "projects",
    module_label: "Projetos / OS",
    title: "Projeto Alpha",
    subtitle: null,
    date: "2027-01-10",
    date_field: "end_date",
    date_label: "Data de término",
    days_remaining: 14,
    bucket: "upcoming",
    status: null,
    ...overrides,
  };
}

function statusColumn(options: { value: string; label: string }[]): ModuleColumnDefinition {
  return {
    key: "status",
    label: "Status",
    type: "select",
    required: false,
    hideable: true,
    options,
    reference_module: null,
    default_hidden: false,
  };
}

test("labels and describes timeline buckets with distinct urgency variants", async () => {
  await i18n.changeLanguage("pt-BR");
  assert.equal(timelineBucketLabel("overdue"), "Vencidos");
  assert.equal(timelineBucketLabel("today"), "Vencem hoje");
  assert.equal(timelineBucketLabel("upcoming"), "Próximos");

  assert.equal(timelineBucketFilterLabel("overdue"), "Vencidos");
  assert.equal(timelineBucketFilterLabel("today"), "Hoje");
  assert.equal(timelineBucketFilterLabel("upcoming"), "Próximos");

  for (const bucket of ["overdue", "today", "upcoming"] as const) {
    assert.ok(timelineBucketDescription(bucket).length > 0);
    assert.ok(isTimelineBucket(bucket));
  }

  assert.equal(isTimelineBucket("later"), false);
  assert.equal(isTimelineBucket(null), false);

  assert.equal(timelineUrgencyVariant("overdue"), "destructive");
  assert.equal(timelineUrgencyVariant("today"), "warning");
  assert.equal(timelineUrgencyVariant("upcoming"), "info");
});

test("formats days remaining and the timeline horizon in pt-BR", async () => {
  await i18n.changeLanguage("pt-BR");
  assert.equal(formatDaysRemaining(-1), "Vencido há 1 dia");
  assert.equal(formatDaysRemaining(-12), "Vencido há 12 dias");
  assert.equal(formatDaysRemaining(0), "Vence hoje");
  assert.equal(formatDaysRemaining(1), "Vence em 1 dia");
  assert.equal(formatDaysRemaining(15), "Vence em 15 dias");

  assert.equal(timelineHorizonLabel(0), "Apenas hoje");
  assert.equal(timelineHorizonLabel(1), "Próximo 1 dia");
  assert.equal(timelineHorizonLabel(90), "Próximos 90 dias");
  assert.equal(timelineHorizonLabel(Number.NaN), "Apenas hoje");
});

test("localizes timeline presentation helpers in English", async () => {
  await i18n.changeLanguage("en");
  try {
    assert.equal(timelineBucketLabel("overdue"), "Overdue");
    assert.equal(timelineBucketLabel("today"), "Due today");
    assert.equal(timelineBucketLabel("upcoming"), "Upcoming");
    assert.equal(timelineBucketFilterLabel("overdue"), "Overdue");
    assert.equal(timelineBucketFilterLabel("today"), "Today");
    assert.equal(timelineBucketFilterLabel("upcoming"), "Upcoming");

    assert.ok(timelineBucketDescription("overdue").length > 0);
    assert.ok(timelineBucketDescription("today").length > 0);
    assert.ok(timelineBucketDescription("upcoming").length > 0);

    assert.equal(formatDaysRemaining(-1), "Overdue by 1 day");
    assert.equal(formatDaysRemaining(-12), "Overdue by 12 days");
    assert.equal(formatDaysRemaining(0), "Due today");
    assert.equal(formatDaysRemaining(1), "Due in 1 day");
    assert.equal(formatDaysRemaining(15), "Due in 15 days");

    assert.equal(timelineHorizonLabel(0), "Today only");
    assert.equal(timelineHorizonLabel(1), "Next 1 day");
    assert.equal(timelineHorizonLabel(90), "Next 90 days");
    assert.equal(timelineHorizonLabel(Number.NaN), "Today only");

    assert.match(
      describeTimelineError(new ApiError(401, "UNAUTHENTICATED", "Unauthenticated.")),
      /session has expired/i,
    );
    assert.match(
      describeTimelineError(new ApiError(0, "NETWORK_ERROR", "Network failure.")),
      /could not connect to the API/i,
    );
    assert.match(describeTimelineError(new ApiError(0, "TIMEOUT", "Timeout.")), /timed out/i);
    assert.equal(describeTimelineError("boom"), timelineErrorFallback());
  } finally {
    await i18n.changeLanguage("pt-BR");
  }
});

test("builds a stable item key from module and record id", () => {
  assert.equal(timelineItemKey({ module_key: "rqs", id: "rqs-42" }), "rqs:rqs-42");
  assert.equal(
    timelineItemKey(item({ module_key: "equipments", id: "equip-1" })),
    "equipments:equip-1",
  );
});

test("groups items by bucket order and preserves API ordering inside groups", () => {
  const items = [
    item({ id: "up-1", bucket: "upcoming", title: "Upcoming 1" }),
    item({ id: "today-1", bucket: "today", title: "Today 1" }),
    item({ id: "over-1", bucket: "overdue", title: "Overdue 1" }),
    item({ id: "up-2", bucket: "upcoming", title: "Upcoming 2" }),
    item({ id: "over-2", bucket: "overdue", title: "Overdue 2" }),
  ];

  const groups = groupTimelineItems(items);

  assert.deepEqual(
    groups.map((group) => group.bucket),
    ["overdue", "today", "upcoming"],
  );
  assert.deepEqual(
    groups[0].items.map((entry) => entry.id),
    ["over-1", "over-2"],
  );
  assert.deepEqual(
    groups[1].items.map((entry) => entry.id),
    ["today-1"],
  );
  assert.deepEqual(
    groups[2].items.map((entry) => entry.id),
    ["up-1", "up-2"],
  );

  assert.deepEqual(groupTimelineItems([]), []);
  assert.deepEqual(
    groupTimelineItems([item({ id: "today-1", bucket: "today" })]).map((group) => group.bucket),
    ["today"],
  );
});

test("derives module filter options in catalog order and skips disabled modules", () => {
  const byModule = {
    rqps: { overdue: 0, today: 1, upcoming: 2, total: 3 },
    projects: { overdue: 1, today: 0, upcoming: 0, total: 1 },
    rqs: { overdue: 0, today: 0, upcoming: 0, total: 0 },
    inspectors: { overdue: 0, today: 0, upcoming: 0, total: 0 },
    unknown_key: { overdue: 0, today: 0, upcoming: 0, total: 0 },
  };

  const options = timelineModuleOptions(byModule, [
    { key: "projects", label: "Projetos / OS", is_enabled: true },
    { key: "rqs", label: "RQS", is_enabled: false },
    { key: "inspectors", label: "Inspetores", is_enabled: true },
    { key: "rqps", label: "RQPS", is_enabled: true },
  ]);

  assert.deepEqual(options, [
    { key: "projects", label: "Projetos / OS" },
    { key: "inspectors", label: "Inspetores" },
    { key: "rqps", label: "RQPS" },
  ]);

  assert.deepEqual(timelineModuleOptions({}, [{ key: "projects", label: "Projetos / OS" }]), []);
  assert.deepEqual(timelineModuleOptions(null, []), []);
});

test("falls back to the raw module key when the catalog label is missing", () => {
  assert.deepEqual(
    timelineModuleOptions(
      {
        consumables: { overdue: 0, today: 0, upcoming: 1, total: 1 },
        projects: { overdue: 0, today: 0, upcoming: 1, total: 1 },
      },
      [{ key: "projects", label: "  " }],
    ),
    [
      { key: "projects", label: "projects" },
      { key: "consumables", label: "consumables" },
    ],
  );

  assert.equal(
    timelineModuleLabel("projects", [{ key: "projects", label: "Projetos / OS" }], "API label"),
    "Projetos / OS",
  );
  assert.equal(timelineModuleLabel("consumables", [], "Consumíveis"), "Consumíveis");
  assert.equal(timelineModuleLabel("consumables", [], null), "consumables");
});

test("resolves friendly status labels from catalog options with raw and empty fallbacks", () => {
  const modules = [
    {
      key: "projects" as ModuleKey,
      columns: [
        statusColumn([
          { value: "in_progress", label: "Em andamento" },
          { value: "finished", label: "Finalizado" },
        ]),
      ],
    },
  ];

  assert.equal(timelineStatusLabel(modules, "projects", "in_progress"), "Em andamento");
  assert.equal(timelineStatusLabel(modules, "projects", "legacy_status"), "legacy_status");
  assert.equal(timelineStatusLabel(modules, "projects", null), TIMELINE_EMPTY_VALUE);
  assert.equal(timelineStatusLabel(modules, "projects", "   "), TIMELINE_EMPTY_VALUE);
  assert.equal(timelineStatusLabel([], "projects", "finished"), "finished");
  assert.equal(timelineStatusLabel([], "projects", undefined), TIMELINE_EMPTY_VALUE);
});

test("maps API, validation, network, timeout and session errors to friendly messages", async () => {
  await i18n.changeLanguage("pt-BR");
  assert.match(
    describeTimelineError(new ApiError(401, "UNAUTHENTICATED", "Não autenticado.")),
    /sessão expirou/i,
  );

  const validation = describeTimelineError(
    new ApiError(422, "VALIDATION_ERROR", "Os dados informados são inválidos.", {
      bucket: ["O filtro de urgência informado é inválido."],
    }),
  );
  assert.match(validation, /filtro de urgência informado é inválido/i);

  assert.match(
    describeTimelineError(
      new ApiError(422, "VALIDATION_ERROR", "Os dados informados são inválidos."),
    ),
    /filtros selecionados são inválidos/i,
  );

  assert.match(
    describeTimelineError(new ApiError(0, "NETWORK_ERROR", "Falha de rede.")),
    /não foi possível conectar à API/i,
  );
  assert.match(
    describeTimelineError(new ApiError(0, "TIMEOUT", "Tempo esgotado.")),
    /tempo limite/i,
  );
  assert.equal(
    describeTimelineError(new ApiError(500, "INTERNAL_ERROR", "Erro interno do servidor.")),
    "Erro interno do servidor.",
  );
  assert.equal(describeTimelineError(new Error("Falha inesperada")), "Falha inesperada");
  assert.equal(describeTimelineError("boom"), timelineErrorFallback());
});
