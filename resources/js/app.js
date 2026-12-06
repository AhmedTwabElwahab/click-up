import Alpine from 'alpinejs';
import listWorkspaceComponent from './components/listWorkspaceComponent';
import workspaceMembersComponent from './components/workspaceMembersComponent';
import workspaceActivityComponent from './components/workspaceActivityComponent';
import toolsShellComponent from './components/toolsShellComponent';
import reconciliationWorkspace from './tools/reconciliation-workspace';

window.Alpine = Alpine;
window.reconciliationWorkspace = reconciliationWorkspace;

Alpine.data('listWorkspaceComponent', listWorkspaceComponent);
Alpine.data('workspaceMembers', workspaceMembersComponent);
Alpine.data('workspaceActivity', workspaceActivityComponent);
Alpine.data('toolsShell', toolsShellComponent);
Alpine.data('reconciliationWorkspace', reconciliationWorkspace);

Alpine.start();
