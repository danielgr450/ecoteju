import { environment } from '../../environments/environment';
import { ChangeDetectorRef, Component, inject } from '@angular/core';
import { ContainerVisionService } from '../container-vision.service';
import { addIcons } from 'ionicons';
import { leaf, homeOutline, mapOutline, timeOutline, add, locationOutline, arrowForward, layersOutline, peopleOutline, bicycleOutline, checkmark, cameraOutline, close, navigateOutline } from 'ionicons/icons';

const levels = [
  { label: 'Disponible', color: '#168357' },
  { label: 'Por llenarse', color: '#9a6800' },
  { label: 'Lleno', color: '#c84048' },
];
const statuses = ['Recibido', 'Asignado', 'En proceso', 'Atendido'];
const incidentTypes = ['Contenedor lleno', 'Contenedor por llenarse', 'Basura desbordada', 'Malos olores', 'Contenedor dañado'];
interface Point { id: number; name: string; place: string; lat: number | null; lng: number | null; level: number; fuente: string; verificado: string; locationStatus: string }
interface User { nombre: string; rol: string }
interface Worker { id: number; nombre: string; correo: string }
type View = 'cuenta' | 'contenedores' | 'personal' | 'inicio' | 'mapa' | 'reportar' | 'historial' | 'admin' | 'recolector';
interface Report {
  id: string;
  numero: number;
  place: string;
  point: number;
  type: string;
  description: string;
  photo?: string;
  evidence?: string;
  priority?: string;
  worker?: string;
  ratingStars?: number;
  ratingComment?: string;
  dates: string[];
}
interface Rating { reporte: number; estrellas: number; comentario?: string; creado?: string; tipo?: string; lugar?: string }

@Component({
  selector: 'app-home',
  templateUrl: 'home.page.html',
  styleUrls: ['home.page.scss', 'home.responsive.scss'],
  standalone: false,
})
export class HomePage {
  private readonly changeDetector = inject(ChangeDetectorRef);
  private readonly containerVision = inject(ContainerVisionService);
  readonly levels = levels;
  readonly statuses = statuses;
  readonly types = incidentTypes;
  points: Point[] = [];
  readonly baseNav: { id: View; label: string; icon: string }[] = [
    { id: 'inicio', label: 'Inicio', icon: 'home-outline' },
    { id: 'mapa', label: 'Mapa', icon: 'map-outline' },
    { id: 'reportar', label: 'Reportar', icon: 'add' },
    { id: 'historial', label: 'Historial', icon: 'time-outline' },
  ];
  get nav(): typeof this.baseNav {
    const links = this.baseNav.filter(link => link.id !== 'reportar' || !this.user || this.role === 'ciudadano');
    if (this.role === 'administrador' || this.role === 'recolector') {
      const gestion = this.role === 'administrador' ? 'admin' : 'recolector';
      const menu: typeof this.baseNav = links.map(link => link.id === 'historial' ? { ...link, id: gestion as View, label: 'Reportes' } : link);
      if (this.role === 'administrador') menu.push({ id: 'personal', label: 'Recolectores', icon: 'people-outline' });
      return menu;
    }
    return links;
  }

  view: View = 'inicio';
  user?: User;
  workers: Worker[] = [];
  workerIds: Record<number, string> = {};
  reports: Report[] = [];
  token = sessionStorage.getItem('ecoteju-sesion') ?? '';
  busy = false;
  register = false;
  account = { nombre: '', correo: '', clave: '' };
  next: View = 'inicio';
  place = '';
  editing = 0;
  draft = this.emptyPoint();
  evidence: Record<number, string> = {};
  workerAccount = { nombre: '', correo: '', clave: '' };
  ratings: Record<number, Rating> = {};
  workerAverage = 0;
  workerRatingTotal = 0;
  workerRatings: Rating[] = [];
  ratingDraft: Record<number, number> = {};

  get role(): string { return this.user?.rol ?? ''; }

  emptyPoint() {
    return { name: '', place: '', lat: null as number | null, lng: null as number | null,
      level: 0, fuente: '', verificado: new Date().toISOString().slice(0, 10), locationStatus: 'por verificar' };
  }
  filter = -1;
  selected?: Point;
  openReport = '';
  point = 0;
  type = '';
  description = '';
  photo = '';
  message = '';
  messageError = false;
  private messageTimer?: ReturnType<typeof setTimeout>;
  photoBusy = false;
  mapFullscreen = false;
  zoom = 15;
  center = { lat: 18.9055, lng: -100.1514 };
  tiles: { x: number; y: number; url: string }[] = [];
  pins: { point: Point; x: number; y: number }[] = [];

  constructor() {
    addIcons({ leaf, homeOutline, mapOutline, timeOutline, add, locationOutline, arrowForward, layersOutline, peopleOutline, bicycleOutline, checkmark, cameraOutline, close, navigateOutline });
    this.updateMap();
    void this.run(async () => {
      if (this.token) {
        this.user = (await this.api<{ usuario: User }>('sesion.php')).usuario;
        await this.loadReports();
      }
      await this.loadPoints();
    });
  }

  private async api<T>(path: string, method = 'GET', data?: object): Promise<T> {
    const headers = new Headers();
    if (this.token) headers.set('Authorization', 'Bearer ' + this.token);
    if (data) headers.set('Content-Type', 'application/json');
    const urls = environment.apiUrls ?? [environment.apiUrl];
    let response: Response | undefined;
    for (const baseUrl of urls) {
      try {
        response = await fetch(baseUrl.replace(/\/$/, '') + '/' + path, {
          method,
          headers,
          body: data && JSON.stringify(data),
        });
        break;
      } catch {
        if (baseUrl === urls[urls.length - 1]) {
          throw new Error('No se pudo conectar con el servicio. Revisa la conexión a internet.');
        }
      }
    }
    if (!response) throw new Error('No se pudo conectar con el servicio.');
    const result = await response.json().catch(() => null);
    if (response.status === 401 && this.token) {
      this.clearSession();
      this.view = 'cuenta';
      void this.loadPoints().then(() => this.changeDetector.markForCheck()).catch(() => undefined);
    }
    if (!response.ok || !result?.success) throw new Error(result?.message ?? 'El servicio no está disponible.');
    return result as T;
  }

  private async run(task: () => Promise<void>): Promise<void> {
    if (this.busy) return;
    this.busy = true;
    this.showMessage('');
    try {
      await task();
    } catch (error) {
      this.showMessage(error instanceof Error ? error.message : 'No se pudo completar la operación.', true);
    } finally {
      this.busy = false;
      this.changeDetector.markForCheck();
    }
  }

  private showMessage(message: string, error = false): void {
    if (this.messageTimer) clearTimeout(this.messageTimer);
    this.message = message;
    this.messageError = error;
    if (message) {
      this.messageTimer = setTimeout(() => {
        this.message = '';
        this.messageError = false;
        this.changeDetector.markForCheck();
      }, 3000);
    }
  }

  private clearSession(): void {
    sessionStorage.removeItem('ecoteju-sesion');
    this.token = '';
    this.user = undefined;
    this.reports = [];
    this.workers = [];
    this.workerIds = {};
    this.evidence = {};
    this.ratings = {};
    this.workerAverage = 0;
    this.workerRatingTotal = 0;
    this.workerRatings = [];
    this.ratingDraft = {};
    this.point = 0;
    this.type = this.description = this.place = this.photo = this.openReport = '';
    this.resetDraft();
  }

  go(view: View): void {
    this.showMessage('');
    if (!this.user && !['inicio', 'mapa', 'cuenta'].includes(view)) {
      this.next = view;
      this.view = 'cuenta';
      this.showMessage('Inicia sesión para continuar.', true);
      return;
    }
    if ((view === 'reportar' && this.role !== 'ciudadano') ||
        (['admin', 'contenedores', 'personal'].includes(view) && this.role !== 'administrador') ||
        (view === 'recolector' && this.role !== 'recolector')) {
      this.showMessage('Tu perfil no tiene permiso para esta acción.', true);
      return;
    }
    this.view = view;
    document.querySelector('ion-content')?.scrollToTop(0);
    if (['admin', 'historial', 'recolector'].includes(view)) void this.run(() => this.loadReports());
    if (view === 'mapa' || view === 'contenedores') void this.run(() => this.loadPoints());
    if (view === 'personal') void this.run(() => this.loadReports());
  }

  async login(): Promise<void> {
    await this.run(async () => {
      if (new TextEncoder().encode(this.account.clave).length > 72) throw new Error('La contraseña debe tener hasta 72 bytes.');
      if (this.register) {
        const result = await this.api<{ message: string }>('registrar.php', 'POST', this.account);
        this.account.clave = '';
        this.register = false;
      this.showMessage(result.message + ' Ya puedes iniciar sesión.');
        return;
      }
      const result = await this.api<{ usuario: User; token: string }>('sesion.php', 'POST', this.account);
      this.user = result.usuario;
      this.token = result.token;
      sessionStorage.setItem('ecoteju-sesion', this.token);
      this.account.clave = '';
      this.go(this.role === 'administrador' ? 'admin' : this.role === 'recolector' ? 'recolector' : this.next);
      this.next = 'inicio';
      await this.loadReports();
      this.showMessage('Sesión iniciada.');
    });
  }

  async logout(): Promise<void> {
    await this.run(async () => {
      await this.api('sesion.php', 'DELETE');
      this.clearSession();
      this.go('inicio');
      this.showMessage('Sesión cerrada.');
    });
  }

  async createWorker(): Promise<void> {
    await this.run(async () => {
      const result = await this.api<{ message: string }>('recolectores.php', 'POST', this.workerAccount);
      this.workerAccount = { nombre: '', correo: '', clave: '' };
      await this.loadReports();
      this.showMessage(result.message);
    });
  }

  private async loadPoints(): Promise<void> {
    this.points = (await this.api<{ puntos: Point[] }>('contenedores.php')).puntos;
    if (this.selected) this.selected = this.points.find(point => point.id === this.selected?.id);
    if (this.point && !this.points.some(point => point.id === this.point)) this.point = 0;
    this.updateMap();
  }

  private async loadReports(): Promise<void> {
    this.reports = (await this.api<{ reportes: Report[] }>('reportes.php')).reportes;
    await this.loadRatings();
    if (this.role === 'administrador') {
      this.workers = (await this.api<{ recolectores: Worker[] }>('recolectores.php')).recolectores;
    }
  }

  private async loadRatings(): Promise<void> {
    if (!this.user || !['ciudadano', 'recolector'].includes(this.role)) return;
    if (this.role === 'ciudadano') {
      const result = await this.api<{ calificaciones: Rating[] }>('calificaciones.php');
      this.ratings = Object.fromEntries(result.calificaciones.map(item => [item.reporte, item]));
      return;
    }
    const result = await this.api<{ promedio: number; total: number; calificaciones: Rating[] }>('calificaciones.php');
    this.workerAverage = result.promedio;
    this.workerRatingTotal = result.total;
    this.workerRatings = result.calificaciones;
    const ratingsByReport = Object.fromEntries(result.calificaciones.map(item => [item.reporte, item]));
    this.reports = this.reports.map(report => ({
      ...report,
      ratingStars: ratingsByReport[report.numero]?.estrellas,
      ratingComment: ratingsByReport[report.numero]?.comentario,
    }));
  }

  setRating(reporte: number, estrellas: number): void {
    this.ratingDraft[reporte] = estrellas;
  }

  starsFor(value: number): string {
    const filled = Math.max(0, Math.min(5, Math.round(value)));
    return '★'.repeat(filled) + '☆'.repeat(5 - filled);
  }

  async submitRating(report: Report): Promise<void> {
    const estrellas = this.ratingDraft[report.numero];
    if (!estrellas) {
      this.showMessage('Selecciona de una a cinco estrellas.', true);
      return;
    }
    await this.run(async () => {
      const result = await this.api<{ message: string }>('calificaciones.php', 'POST', { reporte: report.numero, estrellas });
      delete this.ratingDraft[report.numero];
      await this.loadRatings();
      this.showMessage(result.message);
    });
  }

  async showReport(report: Report): Promise<void> {
    if (this.openReport === report.id) {
      this.openReport = '';
      return;
    }
    await this.run(async () => {
      const result = await this.api<{ reporte: Report }>('reportes.php?id=' + report.numero);
      Object.assign(report, result.reporte);
      this.openReport = report.id;
    });
  }

  editPoint(point: Point): void {
    this.editing = point.id;
    this.draft = { ...point };
  }

  resetDraft(): void {
    this.editing = 0;
    this.draft = this.emptyPoint();
  }

  async savePoint(): Promise<void> {
    await this.run(async () => {
      const path = 'contenedores.php' + (this.editing ? '?id=' + this.editing : '');
      const result = await this.api<{ message: string }>(path, this.editing ? 'PUT' : 'POST', this.draft);
      this.resetDraft();
      await this.loadPoints();
      this.showMessage(result.message);
    });
  }

  async removePoint(point: Point): Promise<void> {
    if (!window.confirm('¿Retirar ' + point.name + ' del mapa?')) return;
    await this.run(async () => {
      const result = await this.api<{ message: string }>('contenedores.php?id=' + point.id, 'DELETE');
      if (this.editing === point.id) this.resetDraft();
      await this.loadPoints();
      this.showMessage(result.message);
    });
  }

  get filteredPoints(): Point[] {
    return this.points.filter(point => this.filter === -1 || point.level === this.filter);
  }

  get visibleReports(): Report[] {
    return this.view === 'recolector' ? this.reports.filter(report => report.worker) : this.reports;
  }

  count(level: number): number {
    return this.points.filter(point => point.level === level).length;
  }

  status(report: Report): string {
    return statuses[report.dates.length - 1];
  }

  setFilter(level: number): void {
    this.filter = level;
    if (this.selected && level !== -1 && this.selected.level !== level) this.selected = undefined;
  }

  selectPoint(point: Point): void {
    this.selected = point;
    if (point.lat !== null && point.lng !== null) {
      this.center = { lat: point.lat, lng: point.lng };
    }
    this.updateMap();
  }

  startReport(point: Point): void {
    this.point = point.id;
    this.go('reportar');
  }

  async attach(event: Event, report?: Report): Promise<void> {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0];
    input.value = '';
    if (!file) return;
    this.showMessage('');
    if (!/^image\/(jpeg|png|webp|gif)$/.test(file.type) || file.size > 1_000_000) {
      this.showMessage('Selecciona una imagen JPG, PNG, WebP o GIF de hasta 1 MB.', true);
      return;
    }
    this.photoBusy = true;
    try {
      const image = await new Promise<string>((resolve, reject) => {
        const reader = new FileReader();
        reader.onload = () => resolve(String(reader.result));
        reader.onerror = reject;
        reader.readAsDataURL(file);
      });
      this.showMessage('Revisando que la imagen muestre un contenedor...');
      const validContainer = await this.containerVision.isContainer(image);
      if (!validContainer) {
        this.showMessage('La imagen debe mostrar un contenedor de residuos.', true);
        return;
      }
      if (report) this.evidence[report.numero] = image;
      else this.photo = image;
    } catch {
      this.showMessage('No se pudo leer la imagen.', true);
    } finally {
      this.photoBusy = false;
      this.changeDetector.markForCheck();
    }
  }

  async submit(): Promise<void> {
    const description = this.description.trim();
    const place = this.place.trim();
    if (this.photoBusy) return;
    if (!this.point && place.length < 3) { this.showMessage('Indica una ubicación válida.', true); return; }
    if (!this.types.includes(this.type)) { this.showMessage('Selecciona un tipo de incidencia.', true); return; }
    if (!description) { this.showMessage('Escribe una descripción.', true); return; }
    await this.run(async () => {
      const result = await this.api<{ message: string }>('reportes.php', 'POST',
        { point: this.point, place, type: this.type, description, photo: this.photo });
      this.point = 0;
      this.type = this.description = this.place = this.photo = '';
      this.go('historial');
      await this.loadReports();
      this.showMessage(result.message);
    });
  }

  async advance(report: Report, recolector?: string, prioridad?: string): Promise<void> {
    if (this.photoBusy || (this.role === 'administrador' && !recolector)) return;
    await this.run(async () => {
      const data = this.role === 'administrador' ? { recolector, prioridad } :
        { accion: report.dates.length === 2 ? 'iniciar' : 'atender', evidence: this.evidence[report.numero] };
      const result = await this.api<{ message: string }>('reportes.php?id=' + report.numero, 'PUT', data);
      delete this.evidence[report.numero];
      this.openReport = '';
      await this.loadReports();
      await this.loadPoints();
      this.showMessage(result.message);
    });
  }

  changeZoom(direction: number): void {
    this.zoom = Math.max(14, Math.min(17, this.zoom + direction));
    this.updateMap();
  }

  resetMap(): void {
    this.zoom = 15;
    this.center = { lat: 18.9055, lng: -100.1514 };
    this.updateMap();
  }

  toggleMapFullscreen(): void {
    this.mapFullscreen = !this.mapFullscreen;
    document.body.style.overflow = this.mapFullscreen ? 'hidden' : '';
  }

  private updateMap(): void {
    const scale = 2 ** this.zoom;
    const project = (lat: number, lng: number) => ({
      x: (lng + 180) / 360 * scale,
      y: (1 - Math.asinh(Math.tan(lat * Math.PI / 180)) / Math.PI) / 2 * scale,
    });
    const center = project(this.center.lat, this.center.lng);
    this.tiles = [];
    for (let x = Math.floor(center.x) - 2; x <= Math.floor(center.x) + 2; x++) {
      for (let y = Math.floor(center.y) - 1; y <= Math.floor(center.y) + 1; y++) {
        this.tiles.push({ x: (x - center.x) * 256, y: (y - center.y) * 256, url: 'https://tile.openstreetmap.org/' + this.zoom + '/' + x + '/' + y + '.png' });
      }
    }
    this.pins = this.points.filter(point => point.lat !== null && point.lng !== null).map(point => {
      const lat = point.lat as number;
      const lng = point.lng as number;
      const position = project(lat, lng);
      return { point, x: (position.x - center.x) * 256, y: (position.y - center.y) * 256 };
    });
  }
}

