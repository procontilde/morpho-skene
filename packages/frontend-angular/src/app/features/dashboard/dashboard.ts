import { Component, OnInit, signal } from '@angular/core';
import { Router, RouterLink, RouterLinkActive, RouterOutlet } from '@angular/router';
import { TranslatePipe } from '@ngx-translate/core';
import { AuthService } from '../../core/services/auth.service';
import { TenantService } from '../../core/services/tenant.service';
import { LanguageSelector } from '../../shared/language-selector/language-selector';
import { NotificationBell } from '../../shared/notification-bell/notification-bell';
import { VoiceChat } from '../../shared/voice-chat/voice-chat';
import { EntityService, VirtualEntity } from '../../core/services/entity.service';

@Component({
  selector: 'app-dashboard',
  imports: [RouterOutlet, RouterLink, RouterLinkActive, TranslatePipe, LanguageSelector, NotificationBell, VoiceChat],
  templateUrl: './dashboard.html',
  styleUrl: './dashboard.scss',
})
export class Dashboard implements OnInit {
  readonly slug: string;
  readonly menuOpen         = signal(false);
  readonly sidebarCollapsed = signal(false);
  readonly isSuperAdmin: () => boolean;
  readonly isAdmin: () => boolean;
  readonly canWrite: () => boolean;
  readonly entities         = signal<VirtualEntity[]>([]);
  readonly treeExpanded     = signal<Record<string, boolean>>({});

  constructor(
    private auth: AuthService,
    tenant: TenantService,
    private router: Router,
    private entityService: EntityService,
  ) {
    this.slug         = tenant.slug ?? '';
    this.isSuperAdmin = auth.isSuperAdmin;
    this.isAdmin      = auth.isAdmin;
    this.canWrite     = auth.canWrite;

    const saved = localStorage.getItem('sidebar-collapsed');
    if (saved !== null) this.sidebarCollapsed.set(saved === 'true');
  }

  ngOnInit(): void {
    this.entityService.list().subscribe(res => this.entities.set(res.data));
  }

  toggleMenu(): void    { this.menuOpen.update(v => !v); }
  closeMenu(): void     { this.menuOpen.set(false); }

  toggleSidebar(): void {
    this.sidebarCollapsed.update(v => {
      const next = !v;
      localStorage.setItem('sidebar-collapsed', String(next));
      return next;
    });
  }

  toggleEntity(slug: string): void {
    this.treeExpanded.update(s => ({ ...s, [slug]: !s[slug] }));
  }

  isEntityExpanded(slug: string): boolean {
    return !!this.treeExpanded()[slug];
  }

  logout(): void {
    this.auth.logout().subscribe({
      next:  () => this.router.navigate(['/login']),
      error: () => { this.auth.clearToken(); this.router.navigate(['/login']); },
    });
  }
}
