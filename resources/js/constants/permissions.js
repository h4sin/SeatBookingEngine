export const PERMISSIONS = {
  DASHBOARD_VIEW: 'dashboard.view',
  EVENTS_VIEW: 'events.view',
  EVENTS_CREATE: 'events.create',
  EVENTS_UPDATE: 'events.update',
  EVENTS_PUBLISH: 'events.publish',
  SEATS_GENERATE: 'seats.generate',
  SEATS_BLOCK: 'seats.block',
  ORDERS_VIEW_ALL: 'orders.view_all',
  ORDERS_RESOLVE_CONFLICT: 'orders.resolve_conflict',
  WEBHOOK_LOGS_VIEW: 'webhook_logs.view',
  SEATS_HOLD: 'seats.hold',
  ORDERS_CREATE: 'orders.create',
  TICKETS_VIEW_OWN: 'tickets.view_own',
} as const;

export type PermissionKey = (typeof PERMISSIONS)[keyof typeof PERMISSIONS];
