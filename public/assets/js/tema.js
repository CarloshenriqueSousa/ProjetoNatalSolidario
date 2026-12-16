// Aplica o tema claro/escuro antes da pintura (arquivo à parte: a CSP do public/.htaccess não permite script inline).
try{var t=localStorage.getItem('ns-theme');if(t){document.documentElement.dataset.theme=t}else if(matchMedia('(prefers-color-scheme: dark)').matches){document.documentElement.dataset.theme='dark'}}catch(e){}
