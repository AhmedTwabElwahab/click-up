import Alpine from 'alpinejs';
import listWorkspaceComponent from './components/listWorkspaceComponent';
import workspaceMembersComponent from './components/workspaceMembersComponent';
import workspaceActivityComponent from './components/workspaceActivityComponent';
import toolsShellComponent from './components/toolsShellComponent';
import dashboardsComponent from './components/dashboardsComponent';

window.Alpine = Alpine;

Alpine.data('listWorkspaceComponent', listWorkspaceComponent);
Alpine.data('workspaceMembers', workspaceMembersComponent);
Alpine.data('workspaceActivity', workspaceActivityComponent);
Alpine.data('toolsShell', toolsShellComponent);
Alpine.data('dashboardsComponent', dashboardsComponent);

Alpine.start();
