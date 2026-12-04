import Alpine from 'alpinejs';
import listWorkspaceComponent from './components/listWorkspaceComponent';
import workspaceMembersComponent from './components/workspaceMembersComponent';
import workspaceActivityComponent from './components/workspaceActivityComponent';

window.Alpine = Alpine;

Alpine.data('listWorkspaceComponent', listWorkspaceComponent);
Alpine.data('workspaceMembers', workspaceMembersComponent);
Alpine.data('workspaceActivity', workspaceActivityComponent);
Alpine.start();
