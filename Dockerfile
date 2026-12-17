FROM python:3.12-slim

WORKDIR /app

RUN pip install --no-cache-dir pymysql cryptography

COPY app/ ./app/
COPY static/ ./static/
COPY server.py cli.py ./

RUN mkdir -p /app/logs/jasmin

EXPOSE 8080 8081

CMD ["python3", "server.py"]
