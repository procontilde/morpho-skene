import { Routes } from '@angular/router';
import { authGuard } from './core/guards/auth.guard';
import { superAdminGuard } from './core/guards/super-admin.guard';
import { workspaceAdminGuard } from './core/guards/workspace-admin.guard';
import { canWriteGuard } from './core/guards/can-write.guard';

export const routes: Routes = [
  { path: '', redirectTo: 'dashboard', pathMatch: 'full' },
  {
    path: 'login',
    loadComponent: () => import('./features/auth/login/login').then(m => m.Login),
  },
  {
    path: 'register',
    loadComponent: () => import('./features/auth/register/register').then(m => m.Register),
  },
  {
    path: 'dashboard',
    loadComponent: () => import('./features/dashboard/dashboard').then(m => m.Dashboard),
    canActivate: [authGuard],
    children: [
      { path: '', redirectTo: 'entities', pathMatch: 'full' },
      {
        path: 'onboarding',
        loadComponent: () => import('./features/onboarding/onboarding-wizard/onboarding-wizard').then(m => m.OnboardingWizard),
      },
      {
        path: 'onboarding/wizard',
        loadComponent: () => import('./features/onboarding/sector-wizard/sector-wizard').then(m => m.SectorWizard),
      },
      {
        path: 'entities',
        loadComponent: () => import('./features/entities/entity-list/entity-list').then(m => m.EntityList),
      },
      {
        path: 'entities/ai-wizard',
        canActivate: [workspaceAdminGuard],
        loadComponent: () => import('./features/entities/agent-wizard/agent-wizard').then(m => m.AgentWizard),
      },
      {
        path: 'entities/new',
        canActivate: [workspaceAdminGuard],
        loadComponent: () => import('./features/entities/entity-form/entity-form').then(m => m.EntityForm),
      },
      {
        path: 'entities/:slug/edit',
        canActivate: [workspaceAdminGuard],
        loadComponent: () => import('./features/entities/entity-form/entity-form').then(m => m.EntityForm),
      },
      {
        path: 'entities/:slug/data',
        loadComponent: () => import('./features/data/data-list/data-list').then(m => m.DataList),
      },
      {
        path: 'entities/:slug/data/new',
        canActivate: [canWriteGuard],
        loadComponent: () => import('./features/data/data-record-form/data-record-form').then(m => m.DataRecordForm),
      },
      {
        path: 'entities/:slug/data/:id/edit',
        canActivate: [canWriteGuard],
        loadComponent: () => import('./features/data/data-record-form/data-record-form').then(m => m.DataRecordForm),
      },
      {
        path: 'settings',
        canActivate: [workspaceAdminGuard],
        loadComponent: () => import('./features/settings/workspace-settings').then(m => m.WorkspaceSettings),
      },
      {
        path: 'notifications',
        loadComponent: () => import('./features/notifications/notification-settings/notification-settings').then(m => m.NotificationSettings),
      },
      {
        path: 'team',
        canActivate: [workspaceAdminGuard],
        loadComponent: () => import('./features/team/team-invitations/team-invitations').then(m => m.TeamInvitations),
      },
      {
        path: 'admin',
        canActivate: [superAdminGuard],
        children: [
          { path: '', redirectTo: 'workspaces', pathMatch: 'full' },
          {
            path: 'workspaces',
            loadComponent: () => import('./features/admin/workspace-list/workspace-list').then(m => m.WorkspaceList),
          },
        ],
      },
    ],
  },
  { path: '**', redirectTo: 'dashboard' },
];
