// Aplica o tema claro/escuro antes da pintura (arquivo à parte: a CSP do public/.htaccess não permite script inline).
// Padrão: claro. O escuro só vale para quem escolheu no botão de tema (fica salvo no navegador).
try{var t=localStorage.getItem('ns-theme');if(t){document.documentElement.dataset.theme=t}}catch(e){}
