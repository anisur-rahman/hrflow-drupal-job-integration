{{- define "hrflow.name" -}}{{ .Release.Name }}-hrflow{{- end -}}
{{- define "hrflow.labels" -}}
app.kubernetes.io/name: hrflow
app.kubernetes.io/instance: {{ .Release.Name }}
app.kubernetes.io/version: {{ .Values.image.tag | quote }}
{{- end -}}
{{- define "hrflow.env" -}}
env:
  - name: HRFLOW_ENV
    value: production
envFrom:
  - configMapRef: { name: {{ include "hrflow.name" . }}-config }
  - secretRef: { name: {{ include "hrflow.name" . }}-secrets }
{{- end -}}
{{- define "hrflow.volumes" -}}
- name: files
  persistentVolumeClaim: { claimName: {{ include "hrflow.name" . }}-files }
{{- end -}}
{{- define "hrflow.mounts" -}}
- { name: files, mountPath: /var/www/html/web/sites/default/files, subPath: public }
- { name: files, mountPath: /var/www/html/private, subPath: private }
{{- end -}}
{{- define "hrflow.podSecurity" -}}
securityContext:
  runAsNonRoot: true
  seccompProfile: { type: RuntimeDefault }
{{- end -}}
{{- define "hrflow.containerSecurity" -}}
securityContext:
  allowPrivilegeEscalation: false
  readOnlyRootFilesystem: false
  capabilities: { drop: [ALL] }
{{- end -}}
