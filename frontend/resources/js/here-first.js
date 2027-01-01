// In the head of a page of ours on another address, before anything is drawn: somebody may be signed in, so "Sign in" and "Join" wait
// for here.js. If that never comes, they show after five seconds all the same.
if (/(?:^|; )fw_here=/.test(document.cookie)) {
    document.documentElement.classList.add('fw-asking');
    setTimeout(() => document.documentElement.classList.remove('fw-asking'), 5000);
}
