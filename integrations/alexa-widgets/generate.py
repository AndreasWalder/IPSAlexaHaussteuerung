"""Generate three static APL widget packages. No credentials or device data."""
import json
from pathlib import Path
ROOT=Path(__file__).parent/'skill-package'/'dataStorePackages'
BG='#141D29'; PANEL='#243448'; ACCENT='#287D78'; TEXT='#FFFFFF'; SUB='#B8C6D8'
FLOORS=['Obergeschoss','Erdgeschoss','Keller','Ganzes Haus']
def t(value,size=16,color=TEXT,**kw):
    return {'type':'Text','text':value,'fontSize':size,'color':color,'maxLines':1,**kw}
def button(label,args,enabled='true',mode='INLINE',width='58dp',color=ACCENT):
    return {'type':'TouchWrapper','width':width,'height':'${viewport.height < 330 ? 34 : 40}','disabled':'${!('+enabled+')}',
            'accessibilityLabel':label,'onPress':{'type':'SendEvent','arguments':args,'flags':{'interactionMode':mode}},
            'item':{'type':'Frame','height':'100%','width':'100%','backgroundColor':'${('+enabled+") ? '"+color+"' : '#394756'}",
                    'borderRadius':'9dp','item':t(label,16,TEXT,textAlign='center',textAlignVertical='center',height='100%')}}
def doc(kind,title):
    header={'type':'Container','direction':'row','alignItems':'center','items':[
        t(title,'${viewport.width < 300 ? 19 : 23}',fontWeight='bold',grow=1),
        button('↻',['iahWidgetV1',kind,'refresh'],width='42dp',color=PANEL)]}
    footer=t("${state && state.updated ? 'Stand '+state.updated : 'Echo in Symcon freigeben'}",12,SUB)
    items=[header]
    if kind!='music':
        # Array inflation is deliberately avoided: fixed slots bind to the live OBJECT.
        for n,floor in enumerate(FLOORS):
            path='state.rows['+str(n)+']'
            cells=[{'type':'Container','grow':1,'items':[t(floor,16,fontWeight='bold'),
                     t('${state && state.enabled && '+path+' ? '+path+".status : 'Keine Daten'}",12,SUB)]}]
            for idx,label in enumerate(['Auf','Zu'] if kind=='blinds' else ['Ein','Aus']):
                cells.append(button(label,['iahWidgetV1',kind,'rule',['OG','EG','KG','ALL'][n],idx,'${'+path+'.hash'+str(idx)+'}'],
                    'state && state.enabled && state.actions && '+path+' && '+path+'.action'+str(idx),
                    width='${viewport.width < 300 ? 48 : 56}',color='#287D78' if idx==0 else '#48637A'))
            items.append({'type':'Frame','backgroundColor':PANEL,'borderRadius':'10dp',
                'item':{'type':'Container','direction':'row','alignItems':'center','padding':'6dp','items':cells}})
    else:
        items += [
            {'type':'Frame','backgroundColor':PANEL,'borderRadius':'12dp','item':{'type':'Container','padding':'12dp','items':[
                t("${state && state.title ? state.title : 'Hausmusik'}",21,fontWeight='bold',maxLines=2),
                t("${state && state.artist ? state.artist : ''}",15,SUB),
                t("${state && state.status ? state.status : 'Echo in Symcon freigeben'}",14,ACCENT)]}},
        ]
        enable='state && state.enabled && state.actions && state.musicEnabled'
        items.append({'type':'Container','direction':'row','justifyContent':'spaceBetween','items':[
            button('«',['iahWidgetV1','music','previous'],enable+' && state.hasTrack','STANDARD','48dp',PANEL),
            button('Pause',['iahWidgetV1','music','pause'],enable+' && state.playing','STANDARD','64dp'),
            button('Play',['iahWidgetV1','music','resume'],enable+' && state.hasTrack && !state.playing','STANDARD','58dp'),
            button('»',['iahWidgetV1','music','next'],enable+' && state.hasTrack','STANDARD','48dp',PANEL)]})
        items.append(button('Bibliothek öffnen',['iahWidgetV1','music','open'],enable,'STANDARD','100%',PANEL))
    items.append(footer)
    for i in items[1:]:i['spacing']='${viewport.height < 330 ? 3 : 7}'
    return {'type':'APL','version':'1.9','theme':'dark','extensions':[{'name':'DataStore','uri':'alexaext:datastore:10'}],
       'settings':{'DataStore':{'dataBindings':[{'namespace':'iah.home.widgets','key':kind,'dataBindingName':'state','dataType':'OBJECT'}]}},
       'mainTemplate':{'parameters':[],'items':[{'type':'Frame','width':'100vw','height':'100vh','backgroundColor':BG,
          'item':{'type':'Container','padding':'10dp','height':'100%','width':'100%','items':items}}]}}
def write(path,content):
    path.parent.mkdir(parents=True,exist_ok=True)
    path.write_text(json.dumps(content,ensure_ascii=False,indent=2)+'\n')
def main():
    for package,kind,title in [('IAHJalousien','blinds','Jalousien'),('IAHLicht','lights','Licht'),('IAHHausmusik','music','Hausmusik')]:
        root=ROOT/package
        write(root/'documents/document.json',doc(kind,title))
        write(root/'datasources/default.json',{})
        write(root/'presentations/default.tpl',{'type':'APL_PRESENTATION','documentUrl':'documents/document.json','datasourceUrl':'datasources/default.json'})
        write(root/'manifest.json',{'packageVersion':'1.0','packageType':'APL_PACKAGE',
            'publishingInformation':{'schemaVersion':'1.0','locales':{'de-DE':[{'targetViewport':'WIDGET_M','metadata':{
                'name':title,'description':'IP-Symcon Haussteuerung – '+title,'keywords':['Haussteuerung',title],
                'iconUri':'https://d3ozx4qyxcxwzd.cloudfront.net/default_icon.png',
                'previews':['https://d3ozx4qyxcxwzd.cloudfront.net/default_preview.png']}}]}},
            'manifest':{'id':package,'version':'1.0.0','installStateChanges':'INFORM','updateStateChanges':'INFORM',
                'presentationDefinitions':[{'url':'presentations/default.tpl'}],'appliesTo':"${viewport.mode == 'HUB'}"}})
if __name__=='__main__':main()
