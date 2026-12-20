import { create } from "zustand";

export interface DrawerEntry {
  id: string;
  type: string;
  payload?: unknown;
}

export type DrawerInput = Omit<DrawerEntry, "id"> & { id?: string };

export interface UiStore {
  sidebarOpen: boolean;
  drawers: DrawerEntry[];
  setSidebarOpen: (open: boolean) => void;
  toggleSidebar: () => void;
  pushDrawer: (drawer: DrawerInput) => string;
  popDrawer: () => DrawerEntry | undefined;
  closeDrawer: (id: string) => void;
  closeAllDrawers: () => void;
}

let drawerSequence = 0;

function createDrawerId(): string {
  drawerSequence += 1;
  return `drawer-${drawerSequence}`;
}

/**
 * Estado de UI global (sem regras de negócio): sidebar e pilha de drawers.
 */
export const useUiStore = create<UiStore>()((set, get) => ({
  sidebarOpen: true,
  drawers: [],

  setSidebarOpen: (sidebarOpen) => set({ sidebarOpen }),

  toggleSidebar: () => set((state) => ({ sidebarOpen: !state.sidebarOpen })),

  pushDrawer: (drawer) => {
    const id = drawer.id ?? createDrawerId();
    const entry: DrawerEntry = {
      id,
      type: drawer.type,
      ...(drawer.payload !== undefined ? { payload: drawer.payload } : {}),
    };
    set((state) => ({ drawers: [...state.drawers, entry] }));
    return id;
  },

  popDrawer: () => {
    const { drawers } = get();
    const last = drawers[drawers.length - 1];
    if (!last) return undefined;
    set({ drawers: drawers.slice(0, -1) });
    return last;
  },

  closeDrawer: (id) =>
    set((state) => ({ drawers: state.drawers.filter((drawer) => drawer.id !== id) })),

  closeAllDrawers: () => set({ drawers: [] }),
}));
