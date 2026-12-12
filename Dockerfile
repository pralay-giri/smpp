FROM python:3.12-slim

WORKDIR /app

COPY app/ ./app/
COPY static/ ./static/
COPY server.py cli.py ./

RUN mkdir -p /app/data /app/logs/jasmin

EXPOSE 8080 8081

CMD ["python3", "server.py"]
