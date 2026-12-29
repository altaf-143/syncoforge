(() => {
const config=JSON.parse(document.getElementById("sf-data").textContent);const {company,services}=config

const aliases = {
 'seo':['seo','search engine optimisation','search engine optimization','google ranking'],
 'ecommerce':['ecommerce','e-commerce','store','online shop','shopping cart','shopify'],
 'social-media':['social media','instagram','facebook','content calendar'],
 'business-automation':['automation','crm','leads','pipeline','dashboard','automate','business automation'],
 'brand-identity':['logo','brand identity','rebrand','branding'],
 'digital-marketing': ['google ads','meta ads','ppc','email marketing','analytics','campaign'],
 'web-design-development': ['web','website','websites','wordpress','landing page'],
 'ui-ux-design': ['ui','ux','prototype','figma','wireframe','interface','design system'],
 'graphic-design': ['graphic','graphics','illustration','poster','flyer','brochure'],
 'media-production': ['film','video','reel','shoot','photography','animation','motion graphics'],
 'ooh-dooh-advertising': ['ooh','dooh','outdoor','billboard','hoarding','screen','led','transit'],
 'event-management': ['event','events','exhibition','venue','expo','conference','logistics'],
 'branding-printing-signage': ['printing','print','signage','vinyl','signboard','collateral'],
 'app-development': ['app','apps','mobile','android','ios','software','internal tool'],
 'atl-btl-campaigns': ['atl','btl','activation','activations','point of sale']
};
const contact = {label:'Start a project',url:'/contact/'};
const directory = {label:'All services',url:'/services/'};
const findServices = (query) => {
  const text=' '+query.toLowerCase().replace(/[^a-z0-9-]+/g,' ')+' ';
  return services.map(service=>({
    service,
    score:[service.name.toLowerCase().replace(/[^a-z0-9-]+/g,' '),...aliases[service.id]].reduce((n,term)=> n+(text.includes(' '+term+' ')?(term.includes(' ')?3:1):0),0)
  })).filter(match=>match.score>0).sort((a,b)=>b.score-a.score).slice(0,3).map(x=>x.service);
};
function guide(messages) {
  const message=messages.at(-1)?.content??'';
  const current=findServices(message);
  const relevant=current.length?current:findServices(messages.filter(x=>x.role==='user').slice(0,-1).map(x=>x.content).join(' '));
  const serviceLinks=relevant.map(s=>({label:s.name,url:'/services/'+s.id+'/'}));
  const sector=[['healthcare',/clinic|medical|hospital\b|doctor/i],['education',/school|college|course|education/i],['hospitality',/resort|hotel/i],['retail',/retail|shop|store/i],['industrial',/manufactur|engineering/i],['exhibitions',/numaish|exhibition|expo/i]].find(x=>x[1].test(message))
  if(sector&&!/cost|quote|price|rates/i.test(message)){
    const scope={healthcare:'For a clinic, start with specialist profiles, hours, directions and a short appointment request.',education:'For admissions, connect a course directory to an enquiry that identifies the course and intake.',hospitality:'For a property, start with rooms, facilities and a direct booking or stay enquiry.',retail:'For a store, connect your product catalogue and signage to a mobile buying journey.',industrial:'For an industrial business, connect technical specifications and project photos to a request for quotation.',exhibitions:'For an exhibition, plan your stand, display artwork and mobile enquiry page around one visitor journey.'}
    return {answer:scope[sector[0]]+' You can customise the brief in our project planner.',links:[{label:'Industry guide',url:'/industries/'+sector[0]+'/'},{label:'Plan a project',url:'/planner/?sector='+sector[0]},...serviceLinks.slice(0,1)]}
  }
  if (/\b(quote|price|pricing|cost|budget|estimate|rates|timeline|duration|turnaround)\b/i.test(message)) {
    return {answer:'We price projects after reviewing the scope. Share the deliverables you need, your preferred timeline, and any budget range you’re comfortable sharing. The project form can open an email or WhatsApp draft for you.',links:[contact,...serviceLinks.slice(0,2)]};
  }
  if (/\b(contact|email address|office|visit|directions|map|where|managing director|founder|ceo|address|location|whatsapp)\b/i.test(message)) {
    return {answer:'SyncoForge Technologies is based in '+company.location+'. '+company.founder+' is the CEO & Founder, and '+company.managingDirector+' is Managing Director. Call '+company.phone+' or email '+company.email+'.',links:[contact,{label:'About us',url:'/about/'}]};
  }
  if (relevant.length>1 && /\b(compare|difference|versus|vs|choose|or)\b/i.test(message)) {
    const [first,second]=relevant;
    return {answer:first.name+': '+first.intro+'\n\n'+second.name+': '+second.intro+'\n\nTell me the main action you want customers to take and I can help narrow down the scope.',links:[...serviceLinks,contact]};
  }
  if (/\b(projects?|portfolio|gallery|blog|articles|guides)\b/i.test(message) && !relevant.length) {
    return {answer:'See the project pages for examples, the gallery for service photography and the Insights section for planning guides.',links:[{label:'Projects',url:'/projects/'},{label:'Gallery',url:'/gallery/'},{label:'Insights',url:'/blog/'}]};
  }
  if (relevant.length) {
    const s=relevant[0];
    return {answer:s.name+' covers '+s.offer.slice(0,3).map(x=>x[0].toLowerCase()).join(', ')+'. '+s.intro+' Tell us the outcome you have in mind so we can discuss a scope.',links:[...serviceLinks,contact]};
  }
  return {answer:'Tell me what you’d like to achieve. For example, do you need a new website or app, promotion for a launch, a brand identity, a video, an outdoor campaign or help running an event?',links:[directory,contact]};
}


window.sfGuide = {guide,findServices,company,services,directory:config.directory};
})();